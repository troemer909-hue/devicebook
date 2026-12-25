<?php

namespace App\Documents;

use Illuminate\Http\UploadedFile;

/** Stellt den Dateityp am Inhalt fest (nicht an Endung oder Client-Angabe) und prüft Größe und Endung gegen die Erlaubnisliste. */
class ContentInspector
{
    /** @return array{mime: string, extension: string}|string  Treffer oder Fehlerschlüssel (documents.*) */
    public function inspect(UploadedFile $file): array|string
    {
        if (! $file->isValid() || ($file->getSize() ?: 0) <= 0) {
            return 'file_empty';
        }
        if ($file->getSize() > (int) config('documents.max_size_kb') * 1024) {
            return 'file_too_large';
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file->getRealPath());
        $mime = preg_replace('/;.*/', '', $mime) ?? $mime;
        $allowed = (array) config('documents.allowed');
        $extension = strtolower($file->getClientOriginalExtension());
        if (! isset($allowed[$mime]) || ! in_array($extension, $allowed[$mime], true)) {
            return 'file_type_not_allowed';
        }
        if ($mime === 'application/zip' && ! $this->isOffice($file->getRealPath(), $extension)) {
            return 'file_type_not_allowed';
        }

        return ['mime' => $mime, 'extension' => $extension];
    }

    /** ZIP nur, wenn es wirklich ein Office-Paket der behaupteten Art ist. */
    private function isOffice(string $path, string $extension): bool
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }
        $marker = $extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
        $ok = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($marker) !== false;
        $zip->close();

        return $ok;
    }
}
