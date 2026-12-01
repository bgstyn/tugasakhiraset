<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

class PublicUploads
{
    public const IMAGE_RULE = 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120';

    private array $written = [];

    public static function messages(array $fields): array
    {
        $messages = [];
        foreach ($fields as $field) {
            $messages[$field.'.uploaded'] = 'Berkas gagal diunggah. Ukuran maksimal 5 MB per berkas.';
            $messages[$field.'.max'] = 'Ukuran berkas maksimal 5 MB.';
            if ($field !== 'document') {
                $messages[$field.'.image'] = 'Gunakan gambar JPEG, PNG, atau WebP.';
                $messages[$field.'.mimes'] = 'Gunakan gambar JPEG, PNG, atau WebP.';
            }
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
