<?php
declare(strict_types=1);

/*
 * Wartung auf dem Server (im Container: php /app/tools/console.php …)
 *
 *   migrate              Schema anlegen bzw. nachziehen (nach jedem Deploy)
 *   cron                 Minuten-Aufgaben einmal ausführen
 *   backup               Sicherung jetzt (VACUUM INTO nach <DATA_DIR>/backups)
 *   login-link <email>   einmaliger Login-Link für den Notfall (60 Minuten gültig)
 *   users                angemeldete Nutzer und ihre Kalender
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Advent\Config;
use Advent\Db;

switch ($argv[1] ?? '') {
    case 'migrate':
        $version = Db::get()->query('PRAGMA user_version')->fetchColumn();
        echo 'Datenbank ' . Config::dbPath() . " ist auf Schema-Version $version.\n";
        break;
    case 'cron':
        echo json_encode(Advent\Cron::run(true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        break;
    case 'backup':
        echo 'Gesichert: ' . Advent\Cron::backup(true) . "\n";
        break;
    case 'login-link':
        $user = Db::one('SELECT * FROM users WHERE lower(email) = lower(?)', [$argv[2] ?? '']);
        if (!$user) {
            fwrite(STDERR, "Kein Nutzer mit dieser E-Mail. Er muss sich vorher einmal angemeldet haben.\n");
            exit(1);
        }
        $url = rtrim(Config::get('APP_URL') ?: (Db::kvGet('app_url') ?: 'http://localhost:8080'), '/');
        echo $url . '/auth/token/' . Advent\Auth::createLoginToken((int) $user['id']) . "\n";
        break;
    case 'users':
        foreach (Db::all('SELECT u.id, u.name, u.email, group_concat(c.title || " (" || m.role || ")", ", ") AS cals FROM users u LEFT JOIN members m ON m.user_id = u.id LEFT JOIN calendars c ON c.id = m.calendar_id GROUP BY u.id') as $u) {
            echo "#{$u['id']} {$u['name']} <{$u['email']}> {$u['cals']}\n";
        }
        break;
    default:
        fwrite(STDERR, "Befehle: migrate, cron, backup, login-link <email>, users\n");
        exit(1);
}
