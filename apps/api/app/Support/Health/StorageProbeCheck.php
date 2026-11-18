<?php

namespace App\Support\Health;

use Illuminate\Support\Facades\Storage;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

class StorageProbeCheck extends Check
{
    public function __construct()
    {
        $this->label('Storage write probe');
    }

    public function run(): Result
    {
        try {
            $disk = Storage::disk();
            $path = 'health/'.uniqid('probe-', true);

            $disk->put($path, 'ok');
            $disk->delete($path);

            return Result::make()->ok('Storage is writable.');
        } catch (\Throwable $e) {
            return Result::make()->failed('Storage probe failed: '.$e->getMessage());
        }
    }
}
