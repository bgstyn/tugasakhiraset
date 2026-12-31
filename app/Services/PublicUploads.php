<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

class PublicUploads
{
    public const IMAGE_RULE = 'nullable|image|mimes:jpeg,png,jpg,webp|max:1024';

    public static function documentRule(mixed $file): string
    {
        return $file instanceof UploadedFile && $file->isValid() && $file->getMimeType() === 'application/pdf'
            ? 'nullable|file|mimes:pdf|max:5120'
            : self::IMAGE_RULE;
    }

    private array $written = [];

    public static function messages(array $fields): array
    {
        $messages = [];
        foreach ($fields as $field) {
            $limit = $field === 'document' ? 'Foto maksimal 1 MB atau PDF maksimal 5 MB.' : 'Foto maksimal 1 MB.';
            $messages[$field.'.uploaded'] = 'Berkas gagal diunggah. '.$limit;
            $messages[$field.'.max'] = $limit;
            $messages[$field.'.image'] = $messages[$field.'.mimes'] = $field === 'document'
                ? 'Gunakan PDF, JPEG, PNG, atau WebP.'
                : 'Gunakan gambar JPEG, PNG, atau WebP.';
        }

        return $messages;
    }

    public function store(UploadedFile $file, string $folder, string $field): string
    {
        if (! in_array($folder, ['assets', 'tickets', 'maintenance', 'approvals'], true)) {
            throw new \InvalidArgumentException('Unknown upload directory');
        }
        try {
            $path = Storage::disk('public')->putFile($folder, $file);
        } catch (FilesystemException $exception) {
            report($exception);
            throw ValidationException::withMessages([$field => 'Berkas belum dapat disimpan. Silakan coba lagi.']);
        }
        if (! $path) {
            throw ValidationException::withMessages([$field => 'Berkas belum dapat disimpan. Silakan coba lagi.']);
        }
        $this->written[] = $path;

        return $path;
    }

    public function transaction(callable $work): mixed
    {
        $batch = clone $this;
        $batch->written = [];
        try {
            return DB::transaction(fn () => $work($batch));
        } catch (\Throwable $exception) {
            foreach ($batch->written as $path) {
                try {
                    Storage::disk('public')->delete($path);
                } catch (\Throwable $cleanupFailure) {
                    report($cleanupFailure);
                }
            }
            throw $exception;
        }
    }
}
