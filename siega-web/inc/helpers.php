<?php
/* Utilidades generales. */

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Ruta base de la web (funciona en raíz o en subcarpeta). */
function base(): string {
    static $b = null;
    if ($b !== null) return $b;
    $doc  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $root = str_replace('\\', '/', realpath(DOJ_ROOT));
    $b = ($doc && str_starts_with($root, $doc)) ? rtrim(substr($root, strlen($doc)), '/') : '';
    return $b;
}
function url(string $p = ''): string { return base() . '/' . ltrim($p, '/'); }
function redirigir(string $p): never { header('Location: ' . url($p)); exit; }

function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function csrf_ok(): bool {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    return is_string($t) && hash_equals(csrf(), $t);
}
function exigir_csrf(): void { if (!csrf_ok()) { http_response_code(400); exit('Sesión caducada. Vuelve atrás y recarga la página.'); } }

function json_out($data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function entrada_json(): array { $d = json_decode(file_get_contents('php://input') ?: '[]', true); return is_array($d) ? $d : []; }

function flash(?string $msg = null, string $tipo = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$tipo, $msg]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}

function iniciales(string $n): string {
    $p = preg_split('/\s+/', trim($n)); $r = '';
    foreach (array_slice($p, 0, 2) as $x) $r .= mb_strtoupper(mb_substr($x, 0, 1));
    return $r ?: '?';
}
function fecha_es(?string $f): string { return $f ? date('d/m/Y', strtotime($f)) : '—'; }
function dinero(int $n): string { return number_format($n, 0, ',', '.') . ' $'; }

/**
 * Formato ligero para el contenido del manual:
 *  - Líneas que empiezan por «- » → lista.  «**texto**» → negrita.  «> » → aviso.
 *  - Línea en blanco → párrafo nuevo.
 */
function formato(string $t): string {
    $t = str_replace("\r", '', trim($t));
    $html = ''; $lista = false;
    foreach (preg_split('/\n\s*\n/', $t) as $bloque) {
        $lineas = explode("\n", $bloque);
        $buf = [];
        $vaciar = function () use (&$buf, &$html) { if ($buf) { $html .= '<p>' . implode('<br>', $buf) . '</p>'; $buf = []; } };
        foreach ($lineas as $l) {
            $l = rtrim($l);
            $inline = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e(ltrim(preg_replace('/^(-|>)\s?/', '', $l))));
            if (preg_match('/^\s*-\s+/', $l)) { $vaciar(); if (!$lista) { $html .= '<ul>'; $lista = true; } $html .= "<li>$inline</li>"; continue; }
            if ($lista) { $html .= '</ul>'; $lista = false; }
            if (str_starts_with($l, '>')) { $vaciar(); $html .= "<div class=\"aviso\">$inline</div>"; continue; }
            $buf[] = $inline;
        }
        if ($lista) { $html .= '</ul>'; $lista = false; }
        $vaciar();
    }
    return $html;
}
/** Texto plano del contenido (para búsquedas, tests y el asistente). */
function plano(?string $t): string { return trim(preg_replace('/\s+/', ' ', str_replace(['**', '> ', "\n- "], ['', '', "\n"], (string)$t))); }

function normaliza(string $s): string {
    $s = mb_strtolower($s);
    return strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
}

function ip_cliente(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0'), 0, 45); }
