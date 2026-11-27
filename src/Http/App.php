<?php
declare(strict_types=1);

namespace Advent\Http;

use Advent\Appreciations;
use Advent\Auth;
use Advent\Calendars;
use Advent\Clock;
use Advent\Config;
use Advent\Db;
use Advent\Doors;
use Advent\Files;
use Advent\Push;
use Advent\Schedule;
use Advent\Types\Ctx;
use Advent\Types\Registry;

/** Ein Router: JSON unter /api/* (POST nur mit X-CSRF-Token), Login unter /auth/*, sonst die App-Hülle. */
final class App
{
    public function handle(string $method, string $uri, array $body, array $files = []): Response
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        try {
            if (str_starts_with($path, '/api/')) {
                if ($method === 'POST' && !$this->csrfOk()) {
                    return Response::json(['error' => 'Sitzung abgelaufen – bitte neu laden.'], 403);
                }
                return $this->api($method, substr($path, 4), $query, $body, $files);
            }
            return match (true) {
                $path === '/auth/google' => Response::redirect(Auth::googleRedirectUrl((string) ($query['next'] ?? '/'))),
                $path === '/auth/callback' => $this->callback($query),
                $path === '/auth/logout' && $method === 'POST' => $this->logout($body),
                $path === '/auth/dev' && $method === 'POST' => $this->devLogin($body),
                (bool) preg_match('#^/auth/token/([a-f0-9]{48})$#', $path, $m) => Response::redirect(Auth::consumeLoginToken($m[1]) ? '/' : '/?login=abgelaufen'),
                (bool) preg_match('#^/join/([A-Za-z0-9_-]{20,80})$#', $path, $m) => Response::redirect('/#/join/' . $m[1]),
                default => $this->shell(),
            };
        } catch (HttpError $e) {
            if (!str_starts_with($path, '/api/')) {
                return Response::redirect('/?fehler=' . rawurlencode($e->getMessage()));
            }
            return Response::json(['error' => $e->getMessage()], $e->status);
        } catch (\Throwable $e) {
            error_log('[advent] ' . $e);
            $msg = Config::isDev() ? $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() : 'Interner Fehler. Bitte noch einmal versuchen.';
            return str_starts_with($path, '/api/') ? Response::json(['error' => $msg], 500) : Response::text($msg, 500);
        }
    }

    private function shell(): Response
    {
        $html = str_replace('{{V}}', \Advent\Assets::version(), (string) file_get_contents(dirname(__DIR__, 2) . '/public/app.html'));
        return new Response(200, $html, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }

    private function csrfOk(): bool
    {
        $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $expected = Auth::csrf();
        return $expected === null || ($token !== '' && hash_equals($expected, $token));
    }

    private function user(): array
    {
        return Auth::user() ?? throw new HttpError('Bitte zuerst anmelden.', 401);
    }

    private function callback(array $q): Response
    {
        if (!empty($q['error'])) {
            return Response::redirect('/?fehler=' . rawurlencode('Anmeldung abgebrochen.'));
        }
        return Response::redirect(Auth::googleCallback((string) ($q['code'] ?? ''), (string) ($q['state'] ?? '')));
    }

    private function logout(array $body): Response
    {
        if (Auth::csrf() !== null && !hash_equals((string) Auth::csrf(), (string) ($body['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')))) {
            return Response::redirect('/');
        }
        Auth::logout();
        return Response::redirect('/');
    }

    private function devLogin(array $body): Response
    {
        Auth::devLogin((string) ($body['name'] ?? ''));
        return Response::redirect(Auth::safeNext((string) ($body['next'] ?? '/')));
    }

    // ---------------------------------------------------------------- API

    private function api(string $method, string $path, array $q, array $body, array $files): Response
    {
        if ($method === 'GET' && $path === '/me') {
            return Response::json($this->me());
        }
        if ($method === 'GET' && preg_match('#^/join/([A-Za-z0-9_-]{20,80})$#', $path, $m)) {
            return Response::json(Calendars::inviteInfo($m[1]) + ['loggedIn' => Auth::user() !== null]);
        }

        $user = $this->user();
        $uid = (int) $user['id'];
        \Advent\Online::touch($user);

        if ($method === 'POST' && preg_match('#^/join/([A-Za-z0-9_-]{20,80})$#', $path, $m)) {
            $cal = Calendars::join($m[1], $user);
            return Response::json(['id' => (int) $cal['id']]);
        }
        if ($method === 'GET' && $path === '/admin') {
            if (!Config::isAdmin($user)) {
                throw HttpError::forbidden('Nur für Admins.');
            }
            return Response::json(\Advent\Admin::overview());
        }
        if ($method === 'GET' && $path === '/types') {
            return Response::json(['types' => Registry::describe()], 200, ['Cache-Control' => 'private, max-age=300']);
        }
        if ($method === 'POST' && $path === '/calendars') {
            $cal = Calendars::create($user, $body);
            return Response::json(['id' => (int) $cal['id']]);
        }
        if ($method === 'POST' && $path === '/upload') {
            $calId = (int) ($body['calendar'] ?? 0);
            Calendars::requireMember($calId, $uid);
            $f = $files['photo'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
                throw HttpError::invalid(($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'Das Bild ist zu groß.' : 'Kein Bild empfangen.');
            }
            return Response::json(['id' => Files::store($calId, $uid, (string) $f['tmp_name'])]);
        }
        if ($method === 'GET' && preg_match('#^/files/([a-f0-9]{24})$#', $path, $m)) {
            $file = Files::find($m[1]);
            if (!$file || !Files::canView($file, $uid) || !is_file(Files::path($file))) {
                throw HttpError::notFound('Bild nicht gefunden.');
            }
            return Response::file(Files::path($file), 'image/jpeg', 'private, max-age=31536000, immutable');
        }
        if ($method === 'POST' && $path === '/dev/time' && Config::isDev()) {
            $to = $body['to'] ?? null;
            if ($to !== null && !preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/', (string) $to)) {
                throw HttpError::invalid('Bitte Datum und Uhrzeit angeben.');
            }
            Clock::travel($to === null ? null : str_replace('T', ' ', (string) $to));
            return Response::json(['ok' => true]);
        }
        if (str_starts_with($path, '/push/')) {
            return $this->push($method, substr($path, 6), $uid, $body);
        }
        if (preg_match('#^/calendars/(\d+)(?:/([a-z-]+))?$#', $path, $m)) {
            return $this->calendar($method, (int) $m[1], $m[2] ?? '', $user, $body);
        }
        if (preg_match('#^/doors/(\d+)(?:/([a-z]+))?$#', $path, $m)) {
            return $this->door($method, (int) $m[1], $m[2] ?? '', $uid, $q, $body);
        }
        throw HttpError::notFound('Unbekannter Endpunkt.');
    }

    private function me(): array
    {
        $user = Auth::user();
        if (!$user) {
            return ['user' => null, 'google' => Auth::googleConfigured(), 'dev' => Config::isDev(), 'now' => Clock::now()];
        }
        $cals = array_map(function ($c) {
            $members = Calendars::members((int) $c['id']);
            $other = $c['role'] === 'owner' ? ($members['partner'] ?? null) : $members['owner'];
            return ['id' => (int) $c['id'], 'title' => $c['title'], 'year' => (int) $c['year'], 'role' => $c['role'], 'partner' => $other ? explode(' ', $other['name'])[0] : null];
        }, Calendars::forUser((int) $user['id']));
        return [
            'user' => ['id' => (int) $user['id'], 'name' => $user['name'], 'firstName' => explode(' ', $user['name'])[0], 'email' => $user['email'], 'avatar' => $user['avatar_url']],
            'csrf' => Auth::csrf(),
            'calendars' => $cals,
            'vapidKey' => Push::publicKey(),
            'push' => Push::hasSubscription((int) $user['id']),
            'admin' => Config::isAdmin($user),
            'dev' => Config::isDev(),
            'now' => Clock::now(),
        ];
    }

    private function push(string $method, string $action, int $uid, array $body): Response
    {
        if ($method !== 'POST') {
            throw HttpError::notFound();
        }
        match ($action) {
            'subscribe' => Push::subscribe($uid, (array) ($body['subscription'] ?? [])),
            'unsubscribe' => Push::unsubscribe($uid, (string) ($body['endpoint'] ?? '')),
            'test' => Push::queue($uid, 'Test vom Adventskalender', 'Benachrichtigungen kommen an. 🎄', '/', 'test'),
            default => throw HttpError::notFound(),
        };
        return Response::json(['ok' => true]);
    }

    // ---------------------------------------------------------------- Kalender

    private function calendar(string $method, int $id, string $action, array $user, array $body): Response
    {
        $uid = (int) $user['id'];
        [$cal, $role] = Calendars::requireMember($id, $uid);

        if ($method === 'GET' && $action === '') {
            return Response::json($this->calendarView($cal, $role, $uid));
        }
        if ($method === 'GET' && $action === 'mine') {
            return Response::json(['doors' => $this->myDoors($cal, $role, $uid)]);
        }
        if ($method === 'GET' && $action === 'appreciation') {
            return Response::json($this->appreciationView($cal, $uid));
        }
        if ($method === 'GET' && $action === 'vouchers') {
            return Response::json(['vouchers' => $this->vouchers($cal, $uid), 'capsules' => $this->capsules($cal, $uid)]);
        }
        if ($method !== 'POST') {
            throw HttpError::notFound();
        }
        switch ($action) {
            case 'invite':
                $token = Calendars::createInvite($cal, $role);
                return Response::json(['url' => Config::appUrl() . '/join/' . $token, 'expiresAt' => Clock::now() + Calendars::INVITE_DAYS * 86400]);
            case 'settings':
                Calendars::update($cal, $role, $body);
                return Response::json(['ok' => true]);
            case 'notify':
                if (array_key_exists('time', $body)) {
                    Calendars::setNotifyTime($id, $uid, (string) $body['time']);
                }
                if (array_key_exists('online', $body)) {
                    Calendars::setNotifyOnline($id, $uid, !empty($body['online']));
                }
                return Response::json(['ok' => true]);
            case 'delete':
                if (trim((string) ($body['confirm'] ?? '')) !== $cal['title']) {
                    throw HttpError::invalid('Zum Löschen bitte den Titel genau so eintippen.');
                }
                Calendars::delete($cal, $role);
                return Response::json(['ok' => true]);
            case 'appreciation':
                Appreciations::save($cal, $uid, array_values((array) ($body['items'] ?? [])));
                return Response::json($this->appreciationView(Calendars::find($id), $uid));
            case 'prefill':
                // „Den Rest von der App befüllen lassen“: alle eigenen leeren Türchen
                return Response::json(['filled' => \Advent\Prefill::run($cal, 'all', [$role])]);
            case 'practice':
                return Response::json(['id' => Doors::practice($cal, $role, (string) ($body['type'] ?? ''), $uid)]);
        }
        throw HttpError::notFound();
    }

    private function calendarView(array $cal, string $role, int $uid): array
    {
        $calId = (int) $cal['id'];
        $members = Calendars::members($calId);
        $other = $members[$role === 'owner' ? 'partner' : 'owner'] ?? null;
        $now = Clock::now();
        $totals = Calendars::totals($calId);
        $scoresByDoor = [];
        foreach (Db::all('SELECT s.door_id, s.user_id, s.points FROM scores s JOIN doors d ON d.id = s.door_id WHERE d.calendar_id = ?', [$calId]) as $s) {
            $scoresByDoor[(int) $s['door_id']][(int) $s['user_id']] = (int) $s['points'];
        }
        $days = [];
        for ($d = 1; $d <= 24; $d++) {
            $days[$d] = ['day' => $d, 'opensAt' => Schedule::openAt($cal, $d), 'open' => $now >= Schedule::openAt($cal, $d), 'doors' => []];
        }
        $filled = 0;
        $mineTotal = 0;
        foreach (Db::all("SELECT * FROM doors WHERE calendar_id = ? AND kind != 'practice' ORDER BY day, id", [$calId]) as $door) {
            $ctx = new Ctx($door, $cal, $members, $uid, $role);
            $open = Doors::isOpen($cal, $door);
            if ($door['kind'] === 'appreciation' && $cal['appreciation_surprise'] && !$open && $door['status'] !== 'done') {
                continue;   // Überraschung: Tag erst verraten, wenn es so weit ist
            }
            if ($door['bonus'] && !$open) {
                continue;   // Bonus-Duelle bleiben bis zum Öffnen geheim
            }
            if ($ctx->isAuthor()) {
                $mineTotal++;
                $filled += $door['status'] !== 'empty' ? 1 : 0;
            }
            $visible = Doors::contentVisible($ctx);
            $type = $door['type'] ? Registry::find($door['type']) : null;
            $days[(int) $door['day']]['doors'][] = [
                'id' => (int) $door['id'],
                'kind' => $door['kind'],
                'bonus' => (bool) $door['bonus'],
                'status' => $door['status'],
                'open' => $open,
                'mine' => $ctx->isAuthor(),
                'forMe' => $ctx->isRecipient() || $door['author_role'] === null,
                'author' => $door['author_role'] ? $ctx->firstName($ctx->authorId()) : null,
                'type' => $visible ? $door['type'] : null,
                'label' => $visible ? $type?->meta()['label'] : null,
                'icon' => $visible ? $type?->meta()['icon'] : null,
                'mode' => $visible ? $type?->meta()['mode'] : null,
                'auto' => $visible && (bool) $door['auto'],
                'points' => $scoresByDoor[(int) $door['id']][$uid] ?? null,
            ];
        }
        $invite = null;
        if ($role === 'owner' && !$other) {
            $inv = Calendars::activeInvite($calId);
            $invite = ['active' => $inv !== null, 'expiresAt' => $inv ? (int) $inv['expires_at'] : null];
        }
        $appr = Appreciations::door($cal);
        $openVouchers = (int) Db::value('SELECT COUNT(*) FROM vouchers v JOIN doors d ON d.id = v.door_id WHERE d.calendar_id = ? AND v.recipient_id = ? AND v.redeemed_at IS NULL', [$calId, $uid]);
        return [
            'calendar' => [
                'id' => $calId, 'title' => $cal['title'], 'year' => (int) $cal['year'], 'distribution' => $cal['distribution'],
                'openTime' => $cal['open_time'], 'autofill' => (bool) $cal['autofill'], 'bonusCount' => (int) $cal['bonus_count'], 'surprise' => (bool) $cal['appreciation_surprise'],
                'appreciationDay' => $cal['appreciation_surprise'] ? null : (int) $cal['appreciation_day'],
                'wordLength' => mb_strlen((string) $cal['final_word']),
                'finalWord' => $role === 'owner' ? $cal['final_word'] : null,
                'isOwner' => $role === 'owner',
            ],
            'me' => ['id' => $uid, 'role' => $role, 'notifyTime' => $members[$role]['notify_time'], 'notifyOnline' => (bool) $members[$role]['notify_online']],
            'members' => array_values(array_map(fn($m) => ['id' => (int) $m['id'], 'name' => $m['name'], 'firstName' => explode(' ', $m['name'])[0], 'avatar' => $m['avatar_url'], 'role' => $m['role'], 'points' => $totals[(int) $m['id']] ?? 0], $members)),
            'partnerJoined' => $other !== null,
            'invite' => $invite,
            'today' => Schedule::currentDay($cal),
            'now' => $now,
            'days' => array_values($days),
            'letters' => Calendars::letters($cal),
            'fill' => ['filled' => $filled, 'total' => $mineTotal],
            'appreciation' => [
                'mine' => Appreciations::count($calId, $uid),
                'other' => $other ? Appreciations::count($calId, (int) $other['id']) : 0,
                'done' => $appr && $appr['status'] === 'done',
            ],
            'vouchers' => $openVouchers,
            'practice' => ($p = Db::one("SELECT id, type FROM doors WHERE calendar_id = ? AND kind = 'practice'", [$calId])) ? ['id' => (int) $p['id'], 'type' => $p['type']] : null,
        ];
    }

    private function myDoors(array $cal, string $role, int $uid): array
    {
        $members = Calendars::members((int) $cal['id']);
        $out = [];
        foreach (Db::all("SELECT * FROM doors WHERE calendar_id = ? AND kind = 'regular' AND author_role = ? ORDER BY day", [$cal['id'], $role]) as $door) {
            $ctx = new Ctx($door, $cal, $members, $uid, $role);
            $type = $door['type'] ? Registry::find($door['type']) : null;
            $opensAt = Schedule::openAt($cal, (int) $door['day']);
            $out[] = [
                'id' => (int) $door['id'], 'day' => (int) $door['day'], 'status' => $door['status'], 'opensAt' => $opensAt,
                'editable' => Clock::now() < $opensAt, 'type' => $door['type'], 'label' => $type?->meta()['label'], 'icon' => $type?->meta()['icon'],
                'mode' => $type?->meta()['mode'], 'auto' => (bool) $door['auto'], 'preview' => $type ? $type->preview($ctx->content) : '',
                'for' => $ctx->firstName($ctx->recipientId()),
            ];
        }
        return $out;
    }

    private function appreciationView(array $cal, int $uid): array
    {
        $calId = (int) $cal['id'];
        $members = Calendars::members($calId);
        $role = Calendars::role($calId, $uid);
        $other = $members[$role === 'owner' ? 'partner' : 'owner'] ?? null;
        $door = Appreciations::door($cal);
        return [
            'items' => array_values(Appreciations::mine($calId, $uid)),
            'otherCount' => $other ? Appreciations::count($calId, (int) $other['id']) : 0,
            'other' => $other ? explode(' ', $other['name'])[0] : null,
            'locked' => Appreciations::locked($cal),
            'lockAt' => $cal['appreciation_surprise'] ? null : Appreciations::lockAt($cal),
            'day' => $cal['appreciation_surprise'] ? null : (int) $cal['appreciation_day'],
            'surprise' => (bool) $cal['appreciation_surprise'],
            'doorId' => $door && Doors::isOpen($cal, $door) ? (int) $door['id'] : null,
            'done' => $door && $door['status'] === 'done',
            'max' => Appreciations::MAX_TEXT,
        ];
    }

    private function vouchers(array $cal, int $uid): array
    {
        $members = Calendars::members((int) $cal['id']);
        $names = [];
        foreach ($members as $r => $m) {
            $names[$r] = explode(' ', $m['name'])[0];
        }
        return array_map(fn($v) => [
            'id' => (int) $v['id'], 'doorId' => (int) $v['door_id'], 'day' => (int) $v['day'], 'text' => $v['text'], 'photo' => $v['photo'],
            'redeemed' => $v['redeemed_at'] !== null, 'redeemedAt' => $v['redeemed_at'] !== null ? (int) $v['redeemed_at'] : null,
            'mine' => (int) $v['recipient_id'] === $uid, 'from' => $names[$v['author_role']] ?? '?',
        ], Db::all('SELECT v.*, d.day, d.author_role FROM vouchers v JOIN doors d ON d.id = v.door_id WHERE d.calendar_id = ? ORDER BY d.day', [$cal['id']]));
    }

    private function capsules(array $cal, int $uid): array
    {
        $members = Calendars::members((int) $cal['id']);
        $role = Calendars::role((int) $cal['id'], $uid);
        $opensAt = \Advent\Types\TimeCapsule::opensAt($cal);
        return array_map(fn($d) => [
            'doorId' => (int) $d['id'], 'day' => (int) $d['day'], 'opensAt' => $opensAt, 'sealed' => Clock::now() < $opensAt,
            'mine' => $d['author_role'] !== $role, 'from' => explode(' ', $members[$d['author_role']]['name'] ?? '?')[0],
        ], Db::all("SELECT * FROM doors WHERE calendar_id = ? AND type = 'capsule' AND status = 'done' ORDER BY day", [$cal['id']]));
    }

    // ---------------------------------------------------------------- Türchen

    private function door(string $method, int $id, string $action, int $uid, array $q, array $body): Response
    {
        [$ctx, $type] = Doors::load($id, $uid);
        if ($method === 'GET' && $action === '') {
            return Response::json(Doors::view($ctx, $type, !empty($q['poll'])));
        }
        if ($method !== 'POST') {
            throw HttpError::notFound();
        }
        switch ($action) {
            case 'fill':
                Doors::fill($ctx, (string) ($body['type'] ?? ''), (array) ($body['data'] ?? []), isset($body['deadline']) ? (string) $body['deadline'] : null);
                break;
            case 'clear':
                Doors::clear($ctx);
                break;
            case 'act':
                Doors::act($ctx, $type, (string) ($body['action'] ?? ''), $body);
                break;
            default:
                throw HttpError::notFound();
        }
        [$ctx, $type] = Doors::load($id, $uid);
        return Response::json(Doors::view($ctx, $type));
    }
}
