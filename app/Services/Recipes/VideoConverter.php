<?php

namespace App\Services\Recipes;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Brings a video into a form every client plays with sound: H.264 or HEVC
 * with AAC in an MP4 file. Platforms also hand out VP9, AV1 and Opus, which
 * phones and Safari show without sound or not at all.
 */
class VideoConverter
{
    private const array VIDEO_CODECS = ['h264', 'hevc'];

    private const array AUDIO_CODECS = ['aac'];

    private const int TIMEOUT_SECONDS = 480;

    /**
     * Path of a playable version of the file: the file itself when it
     * already is one or cannot be read, otherwise a converted copy next
     * to it.
     */
    public function playable(string $file): string
    {
        $codecs = $this->codecs($file);

        if ($codecs === null) {
            return $file;
        }

        $keepsVideo = array_diff($codecs['video'], self::VIDEO_CODECS) === [];
        $keepsAudio = array_diff($codecs['audio'], self::AUDIO_CODECS) === [];

        if ($keepsVideo && $keepsAudio && File::extension($file) === 'mp4') {
            return $file;
        }

        $target = dirname($file).'/playable.mp4';
        $result = Process::timeout(self::TIMEOUT_SECONDS)->run([
            'ffmpeg', '-hide_banner', '-y', '-i', $file,
            '-map', '0:v:0', '-map', '0:a:0?',
            ...($keepsVideo ? ['-c:v', 'copy'] : ['-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p']),
            ...($keepsAudio ? ['-c:a', 'copy'] : ['-c:a', 'aac', '-b:a', '160k']),
            '-tag:v', $keepsVideo && in_array('hevc', $codecs['video'], true) ? 'hvc1' : 'avc1',
            '-movflags', '+faststart',
            $target,
        ]);

        return $result->successful() && is_file($target) ? $target : $file;
    }

    /**
     * Codec names of the streams of the file by kind, or null when ffprobe
     * found no video in it.
     *
     * @return ?array{video: list<string>, audio: list<string>}
     */
    private function codecs(string $file): ?array
    {
        $result = Process::timeout(60)->run([
            'ffprobe', '-v', 'error',
            '-show_entries', 'stream=codec_type,codec_name',
            '-of', 'json', $file,
        ]);
        $streams = json_decode($result->output(), true)['streams'] ?? [];
        $ofKind = fn (string $kind): array => array_column(
            array_filter($streams, fn (array $stream) => ($stream['codec_type'] ?? null) === $kind),
            'codec_name',
        );

        if (! $result->successful() || $ofKind('video') === []) {
            return null;
        }

        return ['video' => $ofKind('video'), 'audio' => $ofKind('audio')];
    }
}
