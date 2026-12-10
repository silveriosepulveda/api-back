<?php
/**
 * Download autenticado de anexos.
 *
 * Antes este script aceitava qualquer caminho em $_GET e não validava sessão.
 * Agora exige sessão do sistema, normaliza o caminho e restringe ao diretório
 * de anexos do projeto.
 */

// O frontend usa x-session-id nas chamadas AJAX, mas links de download são
// abertos em nova aba. Aceita o mesmo sid via query string.
$sidGet = $_GET['sid'] ?? '';
if (is_string($sidGet) && preg_match('/^[a-zA-Z0-9,-]+$/', $sidGet)) {
    session_id($sidGet);
}

@session_start();

$usuario = $_SESSION[session_id()]['usuario'] ?? ($_SESSION['usuarioLogado'] ?? null);
if (!is_array($usuario) || empty($usuario['chave_cadastro'])) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Não autenticado.';
    exit;
}

$arquivo = $_GET['arquivo'] ?? '';
if (!is_string($arquivo) || $arquivo === '' || str_contains($arquivo, "\0")) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Arquivo inválido.';
    exit;
}

$caminho = $_SESSION[session_id()]['caminhoApiLocal'] ?? '';
if (!is_string($caminho) || $caminho === '') {
    $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), DIRECTORY_SEPARATOR);
    $caminho = $docRoot !== '' ? $docRoot . DIRECTORY_SEPARATOR : '';
}
if (!is_string($caminho) || $caminho === '') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Diretório de anexos não configurado.';
    exit;
}

$base = realpath($caminho);
if ($base === false) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Diretório de anexos inválido.';
    exit;
}

$relativo = ltrim(str_replace('\\', '/', $arquivo), '/');
$file = realpath($base . DIRECTORY_SEPARATOR . $relativo);

// Impede path traversal e symlinks para fora do diretório base.
if ($file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Acesso negado.';
    exit;
}

$extensoes = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip', 'rar'];
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
if (!in_array($ext, $extensoes, true) || !is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Arquivo não encontrado.';
    exit;
}

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($file) . '"');
header('Content-Transfer-Encoding: binary');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Content-Length: ' . filesize($file));

while (ob_get_level() > 0) {
    ob_end_clean();
}

readfile($file);
exit;
