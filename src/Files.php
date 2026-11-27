<?php
declare(strict_types=1);

namespace Advent;

use Advent\Http\HttpError;
use Advent\Types\Ctx;

/**
 * Fotos: auf max. 1600 px verkleinert und mit GD neu als JPEG kodiert (EXIF samt Standort fällt weg).
 * Ablage unter <DATA_DIR>/uploads/<kalender>/, außerhalb des Webroots; Auslieferung nur nach Prüfung:
 * Hochladende sehen ihre Bilder immer, alle anderen erst, wenn der Inhalt für sie sichtbar ist.
 */
final class Files
{
    public const MAX_PX = 1600;
    public const MAX_BYTES = 15 * 1024 * 1024;

    public static function dir(int $calId): string
    {
        return Config::dataDir() . '/uploads/' . $calId;
    }

    public static function path(array $file): string
    {
        return self::dir((int) $file['calendar_id']) . '/' . $file['id'] . '.jpg';
    }

    public static function store(int $calId, int $uid, string $tmp): string
    {
        if (!is_file($tmp) || filesize($tmp) > self::MAX_BYTES) {
            throw HttpError::invalid('Das Bild ist zu groß (höchstens 15 MB).');
        }
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw HttpError::invalid('Bitte ein Foto als JPEG, PNG oder WebP hochladen.');
        }
        $img = @imagecreatefromstring((string) file_get_contents($tmp));
        if (!$img) {
            throw HttpError::invalid('Das Bild ließ sich nicht lesen.');
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($tmp);
            $img = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($img, 180, 0),
                6 => imagerotate($img, -90, 0),
                8 => imagerotate($img, 90, 0),
                default => $img,
            };
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::MAX_PX / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));   // Transparenz auf Weiß
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $id = bin2hex(random_bytes(12));
        $dir = self::dir($calId);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        imagejpeg($out, "$dir/$id.jpg", 85);
        Db::run('INSERT INTO files (id, calendar_id, user_id, width, height, created_at) VALUES (?, ?, ?, ?, ?, ?)', [$id, $calId, $uid, $nw, $nh, Clock::now()]);
        return $id;
    }

    /** Ein eigenes Bild aus diesem Kalender, sonst Fehler. */
    public static function requireOwn(string $id, int $calId, int $uid): string
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $id) || !Db::value('SELECT 1 FROM files WHERE id = ? AND calendar_id = ? AND user_id = ?', [$id, $calId, $uid])) {
            throw HttpError::invalid('Das Bild wurde nicht gefunden. Bitte noch einmal hochladen.');
        }
        return $id;
    }

    public static function attach(string $id, string $scope): void
    {
        Db::run('UPDATE files SET scope = ? WHERE id = ?', [$scope, $id]);
    }

    public static function find(string $id): ?array
    {
        return preg_match('/^[a-f0-9]{24}$/', $id) ? Db::one('SELECT * FROM files WHERE id = ?', [$id]) : null;
    }

    public static function canView(array $file, int $uid): bool
    {
        if ((int) $file['user_id'] === $uid) {
            return true;
        }
        $calId = (int) $file['calendar_id'];
        $role = Calendars::role($calId, $uid);
        if ($role === null) {
            return false;
        }
        $scope = (string) $file['scope'];
        if (str_starts_with($scope, 'door:')) {
            $door = Doors::find((int) substr($scope, 5));
            if (!$door || (int) $door['calendar_id'] !== $calId) {
                return false;
            }
            $cal = Calendars::find($calId);
            return Doors::contentVisible(new Ctx($door, $cal, Calendars::members($calId), $uid, $role));
        }
        if (str_starts_with($scope, 'proof:')) {
            return true;   // Nachweise sehen beide
        }
        if ($scope === 'appr:' . $calId) {
            $cal = Calendars::find($calId);
            $door = Appreciations::door($cal);
            return $door && ($door['status'] === 'done' || Db::value('SELECT 1 FROM plays WHERE door_id = ? AND user_id = ? AND started_at IS NOT NULL', [$door['id'], $uid]));
        }
        return false;
    }

    public static function deleteCalendar(int $calId): void
    {
        $dir = self::dir($calId);
        foreach (glob("$dir/*.jpg") ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
