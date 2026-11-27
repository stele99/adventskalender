<?php

declare(strict_types=1);

namespace Advent\Http;

/**
 * HTTPS endet vor der App (Cloudflare / Reverse-Proxy im Docker-Netz). Weiterleitungs-Header werden nur
 * geglaubt, wenn die Anfrage von einem Proxy im eigenen Netz oder von Cloudflare kommt.
 */
final class Proxy
{
    /** Loopback, private Netze (Docker), Link-Local. */
    private const PRIVATE = ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '100.64.0.0/10',
        '::1/128', 'fc00::/7', 'fe80::/10'];

    /** https://www.cloudflare.com/ips/ */
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * Setzt REMOTE_ADDR auf die echte Besucher-IP und HTTPS laut X-Forwarded-Proto – einmal je Anfrage,
     * damit Anmeldesperre, Sitzungscookie und Links überall dieselbe Adresse und dasselbe Schema sehen.
     */
    public static function apply(array &$server): void
    {
        $remote = (string)($server['REMOTE_ADDR'] ?? '');
        if ($remote === '' || !self::isTrusted($remote)) {
            return;
        }
        $server['PROXY_ADDR'] = $remote;
        $server['REMOTE_ADDR'] = self::clientIp($server);
        $proto = strtolower(trim(explode(',', (string)($server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($proto === 'https') {
            $server['HTTPS'] = 'on';
        }
    }

    public static function clientIp(array $server): string
    {
        $remote = (string)($server['REMOTE_ADDR'] ?? '0.0.0.0');
        if (!self::isTrusted($remote)) {
            return $remote;
        }
        $cf = trim((string)($server['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
            return $cf;
        }
        // Von rechts: der erste Eintrag, der nicht selbst ein Proxy ist (weiter links kann der Client fälschen)
        foreach (array_reverse(array_map('trim', explode(',', (string)($server['HTTP_X_FORWARDED_FOR'] ?? '')))) as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                break;
            }
            if (!self::isTrusted($ip)) {
                return $ip;
            }
        }
        return $remote;
    }

    public static function isTrusted(string $ip): bool
    {
        foreach ([...self::PRIVATE, ...self::CLOUDFLARE] as $cidr) {
            if (self::inRange($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    public static function inRange(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $a = @inet_pton($ip);
        $b = @inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bits = (int)$bits;
        $bytes = intdiv($bits, 8);
        if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}
