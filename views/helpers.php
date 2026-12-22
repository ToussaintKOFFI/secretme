<?php
declare(strict_types=1);

function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function route(string $name = 'home', array $params = []): string
{
    $app = require dirname(__DIR__) . '/config/app.php';
    $path = $name === 'home' ? $app['route_base_url'] . '/' : $app['route_base_url'] . '/' . rawurlencode($name);
    return $path . ($params ? '?' . http_build_query($params) : '');
}
function absolute_route(string $name = 'home', array $params = []): string
{
    $app = require dirname(__DIR__) . '/config/app.php';
    return $app['public_origin'] . route($name, $params);
}
function profile_avatar_url(?array $profile): ?string
{
    if (!$profile) return null;
    $avatar = trim((string) ($profile['avatar'] ?? ''));
    if ($avatar === '') return null;
    $id = (int) ($profile['id'] ?? $profile['utilisateur_id'] ?? 0);
    if ($id > 0 && preg_match('/\A[a-f0-9]{48}\z/i', $avatar)) return route('profile-avatar', ['id' => $id]);
    if (str_starts_with($avatar, '/') && !str_starts_with($avatar, '//')) return $avatar;
    return preg_match('~\Ahttps://~i', $avatar) ? $avatar : null;
}
function french_month_short(int $month): string
{
    $months = ['janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'];
    return $months[$month - 1] ?? '';
}
function french_short_date(int $timestamp, bool $withYear = false): string
{
    $days = ['dim.','lun.','mar.','mer.','jeu.','ven.','sam.'];
    $date = ($days[(int) date('w',$timestamp)] ?? '') . ' ' . date('j',$timestamp) . ' ' . french_month_short((int) date('n',$timestamp));
    return $withYear ? $date . ' ' . date('Y',$timestamp) : $date;
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf'] ?? '') . '">'; }
function brand_mark(string $class = 'brand-mark'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 48 48" role="img" aria-label="SecretMe"><path d="M7 20c1-1 6-2 17-2s16 1 17 2l-3 5H10l-3-5Z" fill="currentColor"/><path d="m13 19 3-9c.5-1.6 2-2.6 3.7-2.3l4.4 1 4.4-1c1.7-.3 3.2.7 3.7 2.3l3 9H13Z" fill="currentColor" opacity=".82"/><path d="M14 27c2-2 5-3 10-3s8 1 10 3l-3 9-7 5-7-5-3-9Z" fill="currentColor" opacity=".38"/><path d="M18 31c2-2 4-3 6-3s4 1 6 3" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><circle cx="19" cy="33" r="1.5" fill="currentColor"/><circle cx="29" cy="33" r="1.5" fill="currentColor"/></svg>';
}
function icon(string $name): string
{
    $paths = [
        'home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7h-6v7H4a1 1 0 0 1-1-1V10Z"/>',
        'message'=>'<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/><circle cx="8" cy="12" r=".8" fill="currentColor"/><circle cx="12" cy="12" r=".8" fill="currentColor"/><circle cx="16" cy="12" r=".8" fill="currentColor"/>',
        'envelope'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
        'group'=>'<circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5v1"/>',
        'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01"/>',
        'camera'=>'<path d="M4 7h3l2-3h6l2 3h3a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Z"/><circle cx="12" cy="13" r="4"/>',
        'image'=>'<rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
        'video'=>'<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
        'file'=>'<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'mic'=>'<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v5M9 22h6"/>',
        'gamepad'=>'<path d="M6 8h12a4 4 0 0 1 3.9 4.9l-1 4A3 3 0 0 1 16 19l-3-3h-2l-3 3a3 3 0 0 1-4.9-2.1l-1-4A4 4 0 0 1 6 8Z"/><path d="M7 11v4M5 13h4M16 12h.01M18 14h.01"/>',
        'plus'=>'<path d="M12 5v14M5 12h14"/>',
        'close'=>'<path d="m18 6-12 12M6 6l12 12"/>',
        'spark'=>'<path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Z"/><path d="m19 15 .9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15Z"/>',
        'user'=>'<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
        'settings'=>'<path d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.3.8l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.3-.8l-1.7.6-1.4-2.4 1.4-1.1a7 7 0 0 1 0-1.6l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.3-.8l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.3.8l1.7-.6 1.4 2.4-1.4 1.1a7 7 0 0 1 0 1.5Z" transform="translate(-2 -1)"/>',
        'arrow'=>'<path d="M5 12h14M13 6l6 6-6 6"/>',
        'chevron'=>'<path d="m9 18 6-6-6-6"/>',
        'lock'=>'<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'star'=>'<path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z"/>',
        'pin'=>'<path d="m16 3 5 5-4 1-4 4v5l-3 3v-8l-4-4-2 2-1-1 6-6 7-1Z"/><path d="m4 20 5-5"/>',
        'search'=>'<circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/>',
        'back'=>'<path d="m15 18-6-6 6-6M9 12h12"/>',
        'check'=>'<path d="m5 12 4 4L19 6"/>',
        'shield'=>'<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
        'moon'=>'<path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/>',
        'diamond'=>'<path d="M6 3h12l4 6-10 12L2 9l4-6Z"/><path d="m2 9 20 0M6 3l6 18 6-18M2 9l10 12L22 9"/>',
        'flame'=>'<path d="M12 22c4.2 0 7-2.8 7-6.6 0-2.4-1.3-4.2-3.3-6.4-.2 2-1.1 3.1-2.3 3.7.4-4.1-1.4-7.2-4.3-9.7.2 3.3-1.1 5.2-2.8 7.4C4.9 10.5 4 12.3 4 15.1 4 19 7.2 22 12 22Z"/><path d="M12 22c-2.1 0-3.4-1.3-3.4-3.2 0-1.3.7-2.2 1.6-3.4.1 1.2.7 1.8 1.4 2.1.1-1.8.9-3 2-4.2 1 1.2 1.8 2.8 1.8 4.4 0 2.5-1.4 4.3-3.4 4.3Z"/>',
        'globe'=>'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
        'help'=>'<circle cx="12" cy="12" r="9"/><path d="M9.6 9a2.5 2.5 0 1 1 4.4 1.6c-1 1.1-2 1.4-2 3M12 17h.01"/>',
        'logout'=>'<path d="M10 17l5-5-5-5M15 12H3M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['spark']) . '</svg>';
}
function avatar_initial(?array $user): string { return e(mb_strtoupper(mb_substr((string)($user['nom_affiche'] ?? $user['pseudonyme'] ?? 'S'), 0, 1))); }
