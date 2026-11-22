<?php

namespace App\Http\Controllers;

use App\Models\AppRelease;
use App\Support\AppArtifactFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class CandidateClientDownloadController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse|RedirectResponse
    {
        abort_unless($request->user(), 403);

        $downloadUrl = trim((string) config('alignex.apps.candidate_app_download_url'));

        if ($downloadUrl !== '') {
            return redirect()->away($downloadUrl);
        }

        $release = Schema::hasTable('app_releases')
            ? AppRelease::query()->latestActiveFor(AppRelease::ARTIFACT_CLIENT_APP)->first()
            : null;

        if ($release && AppArtifactFile::isDownloadable($release->absolutePath(), AppRelease::ARTIFACT_CLIENT_APP)) {
            return response()->download($release->absolutePath(), $release->filename, [
                'Content-Type' => 'application/octet-stream',
            ]);
        }

        $package = public_path('downloads/candidate-client/AlignEx-Client-App-0.2.0-win-unpacked.zip');

        if (is_file($package)) {
            return response()->download($package, basename($package), [
                'Content-Type' => 'application/zip',
            ]);
        }

        $installer = collect([
            public_path('downloads/candidate-client/AlignEx-Client-App-Setup-0.1.3.exe'),
            ...(glob(public_path('downloads/candidate-client/AlignEx-Client-App-Setup-*.exe')) ?: []),
            ...(glob(public_path('downloads/candidate-client/AlignEx-Candidate-Client-Setup-*.exe')) ?: []),
            ...(glob($this->candidateAppPath('dist-release/AlignEx-Client-App-Setup-*.exe')) ?: []),
            ...(glob($this->candidateAppPath('dist-release/AlignEx-Candidate-Client-Setup-*.exe')) ?: []),
        ])
            ->filter(fn (string $path): bool => AppArtifactFile::isDownloadable($path, AppRelease::ARTIFACT_CLIENT_APP))
            ->sortByDesc(fn (string $path): int => filemtime($path) ?: 0)
            ->first();

        abort_unless($installer, 404, 'Client app installer has not been compiled yet.');

        return response()->download($installer, basename($installer), [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    private function candidateAppPath(string $childPath): string
    {
        return rtrim((string) config('alignex.apps.candidate_app_path'), '\\/').DIRECTORY_SEPARATOR.$childPath;
    }
}
