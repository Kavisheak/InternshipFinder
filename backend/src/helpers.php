<?php
declare(strict_types=1);

namespace App;

use DateTime;
use DateTimeZone;

class HttpException extends \RuntimeException
{
    public int $status;
    public array $extra;

    public function __construct(int $status, string $message, array $extra = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->extra = $extra;
    }
}

function fail(string $message, int $status = 422, array $extra = []): void
{
    throw new HttpException($status, $message, $extra);
}

/** Current UTC timestamp for DB storage. */
function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Today's calendar date in the local time zone (Asia/Colombo). */
function today(): string
{
    return (new DateTime('now', new DateTimeZone(LOCAL_TZ)))->format('Y-m-d');
}

/** Parse an ISO-8601 datetime from the client (any offset) into a UTC DB string. */
function to_utc(?string $iso): ?string
{
    if (!$iso) return null;
    try {
        $d = new DateTime($iso, new DateTimeZone(LOCAL_TZ));
    } catch (\Exception $e) {
        return null;
    }
    $d->setTimezone(new DateTimeZone('UTC'));
    return $d->format('Y-m-d H:i:s');
}

/** Format a UTC DB datetime as ISO-8601 with Z for the client. */
function iso(?string $utc): ?string
{
    if (!$utc) return null;
    return str_replace(' ', 'T', $utc) . 'Z';
}

function valid_date(?string $d): bool
{
    if (!$d) return false;
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

function str(array $in, string $key, int $max = 255, bool $required = false, string $label = ''): ?string
{
    $v = isset($in[$key]) && is_scalar($in[$key]) ? trim((string)$in[$key]) : '';
    if ($v === '') {
        if ($required) fail(($label ?: ucfirst(str_replace('_', ' ', $key))) . ' is required.');
        return null;
    }
    if (mb_strlen($v) > $max) fail(($label ?: ucfirst(str_replace('_', ' ', $key))) . " must be at most $max characters.");
    return $v;
}

function int_or_null($v): ?int
{
    if ($v === null || $v === '' || !is_numeric($v)) return null;
    return (int)$v;
}

/** Normalise a list of skills (array or comma string) into a unique trimmed array. */
function skills_list($v): array
{
    if (is_string($v)) $v = explode(',', $v);
    if (!is_array($v)) return [];
    $out = [];
    foreach ($v as $s) {
        if (!is_scalar($s)) continue;
        $s = trim((string)$s);
        if ($s !== '' && mb_strlen($s) <= 60) $out[mb_strtolower($s)] = $s;
    }
    return array_values(array_slice($out, 0, 40));
}

function json_list(?string $json): array
{
    if (!$json) return [];
    $v = json_decode($json, true);
    return is_array($v) ? $v : [];
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
}
