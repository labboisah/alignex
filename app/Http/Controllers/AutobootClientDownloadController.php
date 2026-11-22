<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class AutobootClientDownloadController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse|RedirectResponse
    {
        $downloadUrl = trim((string) config('alignex.apps.autoboot_app_download_url'));

        if ($downloadUrl !== '') {
            return redirect()->away($downloadUrl);
        }

        $package = public_path('downloads/autoboot-client/AlignEx-Autoboot-0.1.0-win-unpacked.zip');

        if (is_file($package)) {
            return response()->download($package, basename($package), [
                'Content-Type' => 'application/zip',
            ]);
        }

        $installer = collect([
            public_path('downloads/autoboot-client/AlignEx-Autoboot-0.1.0.exe'),
            public_path('downloads/autoboot-client/AlignEx Autoboot.exe'),
            public_path('downloads/autoboot-client/AlignEx-Autoboot-Setup-*.exe'),
            public_path('downloads/autoboot-client/AlignEx-Autoboot-Portable.exe'),
            ...(glob(public_path('downloads/autoboot-client/AlignEx-Autoboot-*.exe')) ?: []),
            ...(glob(public_path('downloads/autoboot-client/AlignEx Autoboot*.exe')) ?: []),
            ...(glob($this->autobootAppPath('release/*.exe')) ?: []),
            ...(glob($this->autobootAppPath('release/win-unpacked/*.exe')) ?: []),
        ])
            ->filter(fn (mixed $path): bool => is_string($path) && file_exists($path) && is_file($path))
            ->sortByDesc(fn (string $path): int => filemtime($path) ?: 0)
            ->first();

        abort_unless($installer, 404, 'Autoboot client installer has not been compiled yet.');

        return response()->download($installer, basename($installer), [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    private function autobootAppPath(string $childPath): string
    {
        return rtrim((string) config('alignex.apps.autoboot_app_path'), '\\/').DIRECTORY_SEPARATOR.$childPath;
    }
}