<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HandlesReceipts
{
    /** Guarda el comprobante en el disco configurado (local en dev, S3/B2 en producción) y devuelve la ruta relativa. */
    protected function storeReceipt(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, config('filesystems.default'));
    }

    protected function streamReceipt(?string $path): StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.default'));

        abort_if(! $path || ! $disk->exists($path), 404);

        return $disk->response($path);
    }
}
