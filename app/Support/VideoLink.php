<?php

namespace App\Support;

/**
 * بيحوّل رابط فيديو (يوتيوب / فيسبوك / إنستجرام / تيك توك / ملف مباشر) لرابط تضمين (embed).
 * مفيش أي فيديو بيتخزّن عندنا: بنحفظ الرابط بس، وبنبني رابط التشغيل وقت العرض.
 * الـ embed بيتبني من الـ ID المستخرج مش من الرابط الخام، علشان محدش يحقن رابط غريب.
 */
class VideoLink
{
    public const LABELS = [
        'youtube' => 'يوتيوب',
        'facebook' => 'فيسبوك',
        'instagram' => 'إنستجرام',
        'tiktok' => 'تيك توك',
        'file' => 'فيديو مباشر',
    ];

    /**
     * @return array{provider:string,label:string,id:?string,embed:string,embed_auto:?string,thumbnail:?string,is_file:bool}|null
     */
    public static function parse(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 2000) {
            return null;
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        $parts = parse_url($url);
        if (! $parts || empty($parts['host'])) {
            return null;
        }

        $host = strtolower(preg_replace('/^(www\.|m\.|mobile\.)/i', '', $parts['host']));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $q);

        return self::youtube($host, $path, $q)
            ?? self::facebook($host, $path, $q, $url)
            ?? self::instagram($host, $path)
            ?? self::tiktok($host, $path)
            ?? self::file($host, $path, $url);
    }

    protected static function result(string $provider, ?string $id, string $embed, ?string $auto, ?string $thumb, bool $file = false): array
    {
        return [
            'provider' => $provider,
            'label' => self::LABELS[$provider],
            'id' => $id,
            'embed' => $embed,
            'embed_auto' => $auto,
            'thumbnail' => $thumb,
            'is_file' => $file,
        ];
    }

    protected static function youtube(string $host, string $path, array $q): ?array
    {
        $id = null;

        if ($host === 'youtu.be') {
            $id = trim($path, '/');
        } elseif (in_array($host, ['youtube.com', 'music.youtube.com', 'youtube-nocookie.com'], true)) {
            if (preg_match('#^/(?:shorts|embed|live|v)/([A-Za-z0-9_-]{11})#', $path, $m)) {
                $id = $m[1];
            } elseif (! empty($q['v'])) {
                $id = (string) $q['v'];
            }
        } else {
            return null;
        }

        if (! $id || ! preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
            return null;
        }

        $base = "https://www.youtube-nocookie.com/embed/{$id}?playsinline=1&rel=0&modestbranding=1&loop=1&playlist={$id}";

        return self::result('youtube', $id, $base . '&autoplay=1', $base . '&autoplay=1&mute=1', "https://img.youtube.com/vi/{$id}/hqdefault.jpg");
    }

    protected static function facebook(string $host, string $path, array $q, string $url): ?array
    {
        if (! in_array($host, ['facebook.com', 'fb.watch', 'fb.com'], true)) {
            return null;
        }

        $isVideo = $host === 'fb.watch'
            || preg_match('#/(reel|reels|videos|watch|share/v|share/r)(/|$)#', $path)
            || ! empty($q['v']);

        if (! $isVideo) {
            return null;
        }

        $clean = strtok($url, '#');
        $embed = 'https://www.facebook.com/plugins/video.php?show_text=false&width=360&height=640&href=' . rawurlencode($clean);

        return self::result('facebook', null, $embed . '&autoplay=true', null, null);
    }

    protected static function instagram(string $host, string $path): ?array
    {
        if ($host !== 'instagram.com') {
            return null;
        }

        if (! preg_match('#/(reel|reels|p|tv)/([A-Za-z0-9_-]{5,})#', $path, $m)) {
            return null;
        }

        return self::result('instagram', $m[2], "https://www.instagram.com/reel/{$m[2]}/embed/", null, null);
    }

    protected static function tiktok(string $host, string $path): ?array
    {
        if ($host !== 'tiktok.com') {
            return null; // الروابط القصيرة (vm.tiktok.com) لازم تتفتح الأول وتتنسخ كاملة
        }

        if (! preg_match('#/video/(\d{8,25})#', $path, $m)) {
            return null;
        }

        return self::result('tiktok', $m[1], "https://www.tiktok.com/player/v1/{$m[1]}?autoplay=1&loop=1&music_info=0&description=0&rel=0", null, null);
    }

    protected static function file(string $host, string $path, string $url): ?array
    {
        if (! preg_match('#\.(mp4|webm|mov|m4v)$#i', $path)) {
            return null;
        }

        $clean = strtok($url, '#');

        return self::result('file', null, $clean, $clean, null, true);
    }
}
