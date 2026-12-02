<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AvatarService
{
    private const DISK = 'public';

    private const DIRECTORY = 'avatars';

    /**
     * MIME types accepted for avatars, mapped to file extensions.
     *
     * @var array<string, string>
     */
    private const ALLOWED_MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function replaceWithUpload(User $user, UploadedFile $file): void
    {
        $ext = self::ALLOWED_MIME_EXT[$file->getMimeType() ?? ''] ?? 'jpg';
        $name = sprintf('user_%d_%s.%s', $user->getKey(), Str::lower(Str::random(12)), $ext);

        $path = $file->storeAs(self::DIRECTORY, $name, self::DISK);

        $this->swap($user, $path);
    }

    private function swap(User $user, string $path): void
    {
        $previous = $user->avatar_path;

        $user->update(['avatar_path' => $path]);

        if ($previous !== null
            && Storage::disk(self::DISK)->exists($previous)
            && $previous !== $path) {
            Storage::disk(self::DISK)->delete($previous);
        }
    }
}
