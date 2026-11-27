<?php
declare(strict_types=1);

namespace Advent\Types;

use Advent\Files;
use Advent\Http\HttpError;
use Advent\Text;

/**
 * Ein Türchen-Typ besteht aus drei Teilen: Formular zum Befüllen (fields), Spielansicht im Browser
 * (public/js/games/<key>.js) und Auswertung hier in PHP (view/act).
 *
 * Felder mit 'secret' => true landen in solution_json und gehen nie an den Browser des Empfängers.
 */
abstract class DoorType
{
    public const KEY = '';

    /** label, group, mode (live|async), icon, input (was man eingibt), about, ideas, mvp */
    abstract public function meta(): array;

    /** Formular-Schema für den Browser. */
    public function fields(): array
    {
        return [];
    }

    /** Beispielinhalt (Übungsraum und „Beispiel übernehmen“). */
    public function sample(): array
    {
        return [];
    }

    public function live(): bool
    {
        return $this->meta()['mode'] === 'live';
    }

    /** Wer spielt (Standard: beide). Typen mit Spielleiter geben nur den Empfänger zurück. */
    public function players(Ctx $c): array
    {
        return $c->memberIds();
    }

    /** Kurzbeschreibung des Inhalts für „Meine Türchen“. */
    public function preview(array $content): string
    {
        return '';
    }

    /** Daten für die Spielansicht dieses Nutzers. Darf Lösungen nur zeigen, wenn er sie sehen darf. */
    abstract public function view(Ctx $c): array;

    public function act(Ctx $c, string $action, array $body): void
    {
        throw HttpError::invalid('Unbekannte Aktion.');
    }

    /** Darf man allein starten (der andere spielt später)? Nicht bei rundenbasierten Spielen zu zweit. */
    public function soloAllowed(): bool
    {
        return true;
    }

    /** Liegt die Frist bei diesem Typ in der Hand des Erstellers? */
    public function hasDeadline(): bool
    {
        return $this->meta()['mode'] === 'async' && static::KEY !== 'voucher';
    }

    /**
     * Prüft die Eingaben gegen fields() und teilt sie in Inhalt und Lösung.
     * @return array{0:array,1:array} [content, solution]
     */
    public function normalize(array $in, int $calId, int $uid): array
    {
        $content = [];
        $solution = [];
        foreach ($this->fields() as $f) {
            $name = $f['name'];
            if ($f['kind'] === 'list') {
                $items = array_values(array_filter((array) ($in[$name] ?? []), 'is_array'));
                $cleanItems = [];
                foreach ($items as $item) {
                    $row = [];
                    $empty = true;
                    foreach ($f['fields'] as $sub) {
                        $row[$sub['name']] = $this->cleanValue($sub, $item[$sub['name']] ?? '', $calId, $uid);
                        if ($row[$sub['name']] !== '' && $row[$sub['name']] !== null) {
                            $empty = false;
                        }
                    }
                    if ($empty) {
                        continue;
                    }
                    foreach ($f['fields'] as $sub) {
                        if (!empty($sub['required']) && ($row[$sub['name']] === '' || $row[$sub['name']] === null)) {
                            throw HttpError::invalid($f['label'] . ': „' . $sub['label'] . '“ fehlt bei Eintrag ' . (count($cleanItems) + 1) . '.');
                        }
                    }
                    $cleanItems[] = $row;
                }
                $min = $f['min'] ?? 0;
                $max = $f['max'] ?? 20;
                if (count($cleanItems) < $min) {
                    throw HttpError::invalid($f['label'] . ': mindestens ' . $min . ' Einträge.');
                }
                $cleanItems = array_slice($cleanItems, 0, $max);
                $pub = [];
                $sec = [];
                foreach ($cleanItems as $row) {
                    $p = [];
                    $s = [];
                    foreach ($f['fields'] as $sub) {
                        if (!empty($sub['secret'])) {
                            $s[$sub['name']] = $row[$sub['name']];
                        } else {
                            $p[$sub['name']] = $row[$sub['name']];
                        }
                    }
                    $pub[] = $p;
                    $sec[] = $s;
                }
                $content[$name] = $pub;
                if (array_filter($sec)) {
                    $solution[$name] = $sec;
                }
                continue;
            }
            $value = $this->cleanValue($f, $in[$name] ?? '', $calId, $uid);
            if (!empty($f['required']) && ($value === '' || $value === null)) {
                throw HttpError::invalid('Bitte „' . $f['label'] . '“ ausfüllen.');
            }
            if (!empty($f['secret'])) {
                $solution[$name] = $value;
            } else {
                $content[$name] = $value;
            }
        }
        return [$content, $solution];
    }

    private function cleanValue(array $f, mixed $value, int $calId, int $uid): mixed
    {
        return match ($f['kind']) {
            'photo' => ($value !== '' && $value !== null) ? Files::requireOwn((string) $value, $calId, $uid) : null,
            'number' => is_numeric($value) ? (string) (0 + $value) : (trim((string) $value) === '' ? '' : throw HttpError::invalid('„' . $f['label'] . '“ muss eine Zahl sein.')),
            default => Text::clean($value, $f['maxlength'] ?? ($f['kind'] === 'textarea' ? 1000 : 200)),
        };
    }

    /** Alle Foto-IDs im Inhalt (für die Freigabe der Bilder). */
    public function photos(array $content): array
    {
        $ids = [];
        foreach ($this->fields() as $f) {
            if ($f['kind'] === 'photo' && !empty($content[$f['name']])) {
                $ids[] = $content[$f['name']];
            }
            if ($f['kind'] === 'list') {
                foreach ($f['fields'] as $sub) {
                    if ($sub['kind'] === 'photo') {
                        foreach ((array) ($content[$f['name']] ?? []) as $item) {
                            if (!empty($item[$sub['name']])) {
                                $ids[] = $item[$sub['name']];
                            }
                        }
                    }
                }
            }
        }
        return $ids;
    }

    /** Punkte für ein Duell: 3 Sieg, 1 zweiter Platz, Gleichstand 2/2. */
    protected static function duelPoints(array $valueByUid, bool $lowerWins): array
    {
        $uids = array_keys($valueByUid);
        if (count($uids) < 2) {
            return array_fill_keys($uids, 2);
        }
        [$a, $b] = $uids;
        if ($valueByUid[$a] == $valueByUid[$b]) {
            return [$a => 2, $b => 2];
        }
        $aWins = $lowerWins ? $valueByUid[$a] < $valueByUid[$b] : $valueByUid[$a] > $valueByUid[$b];
        return $aWins ? [$a => 3, $b => 1] : [$a => 1, $b => 3];
    }
}
