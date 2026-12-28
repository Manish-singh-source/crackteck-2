<?php

namespace App\Helpers;

use App\Services\FirebaseStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class FileUpload
{
    public static function fileUpload(?UploadedFile $file, string $path = ''): string
    {
        if (! $file instanceof UploadedFile) {
            return '';
        }

        $path = self::normalizePath($path !== '' ? $path : 'uploads/crm/');

        if (self::shouldUseFirebase()) {
            return app(FirebaseStorageService::class)->upload($file, $path);
        }

        $fullPath = public_path($path);
        if (! File::exists($fullPath)) {
            File::makeDirectory($fullPath, 0755, true);
        }

        $filename = self::generateFilename($file);
        $file->move($fullPath, $filename);

        return $path.$filename;
    }

    public static function updateFileUpload(?UploadedFile $file, ?string $oldFilePath = '', string $path = ''): string
    {
        if (! $file instanceof UploadedFile) {
            return (string) $oldFilePath;
        }

        self::deleteFile($oldFilePath);

        return self::fileUpload($file, $path);
    }

    public static function deleteFile(?string $filePath): bool
    {
        if (empty($filePath)) {
            return false;
        }

        if (self::shouldUseFirebase()) {
            return app(FirebaseStorageService::class)->delete($filePath);
        }

        $localPath = public_path($filePath);
        if (! File::exists($localPath)) {
            return false;
        }

        return File::delete($localPath);
    }

    public static function shouldUseFirebase(): bool
    {
        return config('services.firebase.upload_disk') === 'firebase';
    }

    protected static function normalizePath(string $path): string
    {
        return rtrim(trim($path), '/').'/';
    }

    protected static function generateFilename(UploadedFile $file): string
    {
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = $file->getClientOriginalExtension();
        $slug = Str::slug($name);
        $slug = $slug !== '' ? $slug : 'file';

        return $slug.'-'.time().'-'.Str::lower(Str::random(8)).($extension ? '.'.$extension : '');
    }

    public static function storeBase64File(string $path, string $base64Data): void
    {
        if (self::shouldUseFirebase()) {
            app(FirebaseStorageService::class)->storeBase64($path, $base64Data);
        } else {
            $fullPath = public_path($path);
            $directory = dirname($fullPath);

            if (! File::exists($directory)) {
                File::makeDirectory($directory, 0755, true);
            }

            $data = base64_decode($base64Data);
            File::put($fullPath, $data);
        }
    }
}
