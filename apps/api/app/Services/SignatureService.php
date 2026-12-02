<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class SignatureService
{
    private const DISK = 'public';

    private const DIRECTORY = 'signatures';

    /**
     * MIME types accepted for signatures, mapped to file extensions.
     *
     * @var array<string, string>
     */
    private const ALLOWED_MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Replace the signature with a file uploaded by the user or an admin.
     *
     * Previous files are deliberately kept (unlike avatars): approval
     * snapshots freeze signature_path at submit time, so historical
     * documents must keep resolving the file they were printed with.
     */
    public function replaceWithUpload(User $user, UploadedFile $file): void
    {
        $ext = self::ALLOWED_MIME_EXT[$file->getMimeType() ?? ''] ?? 'jpg';
        $name = sprintf('user_%d_%s.%s', $user->getKey(), Str::lower(Str::random(12)), $ext);

        $path = $file->storeAs(self::DIRECTORY, $name, self::DISK);

        $user->update(['signature_path' => $path]);
    }
}
