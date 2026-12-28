<?php

namespace App\Services\Identity;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Photos privées des athlètes et des comptes, rangées dans photo_path. */
class PhotoStorage
{
    public const RULES = ['image', 'mimes:jpg,png,webp', 'max:2048'];

    /** Aucun fichier orphelin : la nouvelle photo part si l'écriture échoue, l'ancienne si elle réussit. */
    public function replace(Model $owner, ?UploadedFile $photo, string $folder, Closure $write): void
    {
        $old = $owner->getAttribute('photo_path');
        $new = $photo?->store($folder, 'local') ?: null;

        if ($new) {
            $owner->forceFill(['photo_path' => $new]);
        }

        try {
            DB::transaction($write);
        } catch (Throwable $e) {
            if ($new) {
                Storage::disk('local')->delete($new);
            }

            throw $e;
        }

        if ($new && $old) {
            Storage::disk('local')->delete($old);
        }
    }
}
