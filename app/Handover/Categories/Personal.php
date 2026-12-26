<?php

namespace App\Handover\Categories;

use App\Handover\DocumentMover;
use App\Handover\HandoverCategory;
use App\Handover\HandoverContext;
use App\Models\Device;
use App\Models\Training;
use App\Models\TrainingParticipant;

/**
 * Personenbezogenes: Einweisungen (Einweiser, Teilnehmer) samt Einweisungsnachweisen des Vorbesitzers. Voreinstellung: nicht übernommen;
 * dann bleiben die Einweisungen beim Vorbesitzer (Archivkopie) und der neue Kunde sieht sie nicht. Verantwortliche und Kontakte folgen,
 * sobald sie am Gerät geführt werden.
 */
class Personal implements HandoverCategory
{
    public function key(): string
    {
        return 'personal';
    }

    public function default(): bool
    {
        return false;
    }

    public function mandatory(): bool
    {
        return false;
    }

    private function types(): array
    {
        return config('handover.document_types.personal');
    }

    public function count(Device $device): int
    {
        return Training::query()->where('device_id', $device->id)->count() + DocumentMover::count($device->id, $this->types(), []);
    }

    public function apply(HandoverContext $context, bool $carried): void
    {
        DocumentMover::apply($context, $this->types(), [], $carried);
        foreach ($context->devices as $device) {
            $trainings = Training::query()->where('device_id', $device->id)->with('participants')->get();
            if (! $carried) {
                foreach ($trainings as $t) {
                    $context->keep('trainings', ['device_id' => $device->id, 'trained_on' => $t->trained_on->toDateString(), 'topic' => $t->topic, 'trainer_name' => $t->trainer_name, 'participants' => $t->participants->map(fn ($p) => ['name' => $p->name, 'role' => $p->role])->all()]);
                }

                continue;
            }
            Training::query()->where('device_id', $device->id)->update(['organization_id' => $context->to->id]);
            TrainingParticipant::query()->whereIn('training_id', $trainings->pluck('id'))->update(['organization_id' => $context->to->id]);
        }
    }
}
