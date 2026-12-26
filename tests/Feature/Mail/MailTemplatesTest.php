<?php

namespace Tests\Feature\Mail;

use App\Models\MailLog;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\DigestMail;
use App\Notifications\EventMail;
use App\Notifications\InvitationNotification;
use App\Notifications\PasswordResetNotification;
use App\Notifications\SupportAccessRequested;
use App\Notifications\TemplatedMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class MailTemplatesTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private const FOOTER = ['de' => 'automatisch von', 'en' => 'sent automatically', 'ru' => 'автоматически', 'tr' => 'otomatik olarak'];

    /** @return class-string<TemplatedMail>[] */
    private function templates(): array
    {
        $classes = [];
        foreach ((new Finder)->files()->in(app_path('Notifications'))->name('*.php') as $file) {
            $class = 'App\\Notifications\\'.$file->getBasename('.php');
            if (is_subclass_of($class, TemplatedMail::class) && ! (new \ReflectionClass($class))->isAbstract()) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    private function user(string $locale): User
    {
        $this->actingAsSystem();
        $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'locale' => $locale, 'name' => 'Erika Muster']);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $user;
    }

    private function inLocale(string $locale, \Closure $callback): mixed
    {
        $before = app()->getLocale();
        app()->setLocale($locale);
        try {
            return $callback();
        } finally {
            app()->setLocale($before);
        }
    }

    public function test_alle_vorlagen_sind_erfasst(): void
    {
        $this->assertEqualsCanonicalizing([DigestMail::class, EventMail::class, InvitationNotification::class, PasswordResetNotification::class, SupportAccessRequested::class], $this->templates());
    }

    public function test_jede_vorlage_erscheint_in_der_sprache_des_empfaengers(): void
    {
        Notification::fake();
        $seenSubjects = [];
        foreach (['de', 'en', 'ru', 'tr'] as $locale) {
            $user = $this->user($locale);
            foreach ($this->templates() as $class) {
                $notification = $class::sample()->locale($locale);
                $user->notify($notification);
                Notification::assertSentTo($user, $class, fn ($n) => $n->locale === $locale);

                // Darstellung in der Sprache des Empfängers
                $mail = $this->inLocale($locale, fn () => $notification->toMail($user));
                $html = (string) $this->inLocale($locale, fn () => $mail->render());
                $subject = $this->inLocale($locale, fn () => $notification->toMail($user)->subject);
                $this->assertNotEmpty($subject);
                $this->assertStringNotContainsString('auth.mail', $html, "$class/$locale: Textschlüssel statt Text");
                $this->assertDoesNotMatchRegularExpression('/(?<![a-z])(mail|auth|support)\.[a-z_]+\.?[a-z_]*(?=[\s<])/', strip_tags($html), "$class/$locale: Textschlüssel sichtbar");
                $this->assertStringContainsString('Erika Muster', $html);
                $this->assertStringContainsString(self::FOOTER[$locale], $html, "$class/$locale: Fußzeile");
                $this->assertStringContainsString('DeviceBook', $html);
                if (property_exists($class, 'token')) {
                    $this->assertStringContainsString('beispiel-token', $html, 'Link mit Token');
                }
                $seenSubjects[$class][$locale] = $subject;
            }
        }
        foreach ($seenSubjects as $class => $subjects) {
            $this->assertCount(4, array_unique($subjects), "$class: Betreff je Sprache verschieden");
        }
    }

    public function test_versand_ueber_die_queue_mit_protokoll(): void
    {
        config(['queue.default' => 'database']);
        $user = $this->user('ru');
        $user->notify(PasswordResetNotification::sample()->locale('ru'));

        $this->assertSame(1, DB::table('jobs')->count(), 'wird nicht im Request versendet');
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());

        Artisan::call('queue:work', ['--once' => true, '--tries' => 1]);

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Сброс пароля', $messages[0]->getOriginalMessage()->getSubject());

        $log = MailLog::query()->sole();
        $this->assertSame(['PasswordResetNotification', 'sent', 'ru', $user->id], [$log->template, $log->status, $log->locale, $log->user_id]);
        $this->assertStringNotContainsString($user->email, json_encode($log->toArray()), 'keine Adresse im Protokoll');
    }

    public function test_fehlgeschlagener_versand_wird_protokolliert(): void
    {
        $notification = InvitationNotification::sample()->locale('tr');
        $notification->failed(new \RuntimeException('550 Mailbox erika@example.test unbekannt'));

        $log = MailLog::query()->sole();
        $this->assertSame('failed', $log->status);
        $this->assertSame('tr', $log->locale);
        $this->assertStringContainsString('[adresse]', $log->error);
        $this->assertStringNotContainsString('erika@', $log->error);

        $this->assertSame(0, Artisan::call('mail:log', ['--failed' => true]));
        $this->assertStringContainsString('InvitationNotification', Artisan::output());
    }

    public function test_layout_texte_sind_in_allen_sprachen_vorhanden(): void
    {
        foreach (['de', 'en', 'ru', 'tr'] as $locale) {
            foreach (['hello', 'error', 'regards', 'footer', 'trouble'] as $key) {
                $this->assertTrue(app('translator')->has("mail.$key", $locale, false), "mail.$key fehlt in $locale");
            }
        }
    }
}
