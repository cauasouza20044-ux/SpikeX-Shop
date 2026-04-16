<?php
session_start();
require 'db.php';

if (empty($_SESSION['uid'])) {
    header('Location: login.php');
    exit;
}

$uid    = $_SESSION['uid'];
$beatId = intval($_GET['beat'] ?? 0);
// type: mp3 | wav | stems
$type   = $_GET['type'] ?? 'mp3';
if (!in_array($type, ['mp3', 'wav', 'stems'])) $type = 'mp3';

if ($beatId <= 0) {
    http_response_code(400);
    die('Parâmetro inválido.');
}

// Verificar se o utilizador comprou este beat e qual a licença
$chk = $conn->prepare('SELECT license_type FROM purchases WHERE user_id = ? AND beat_id = ?');
$chk->bind_param('ii', $uid, $beatId);
$chk->execute();
$chk->store_result();
$chk->bind_result($licenseType);
$hasPurchased = $chk->fetch();
$chk->close();

// Admins podem sempre descarregar tudo
$adminRow = $conn->query("SELECT is_admin FROM users WHERE id = $uid")->fetch_assoc();
$isAdmin  = !empty($adminRow['is_admin']);

if (!$hasPurchased && !$isAdmin) {
    http_response_code(403);
    die('Acesso não autorizado. <a href="index.php">Voltar ao catálogo</a>');
}

// Verificar permissão por licença
// basic    → só mp3
// premium  → mp3 + wav
// unlimited→ mp3 + wav + stems
if (!$isAdmin) {
    if ($type === 'wav' && $licenseType === 'basic') {
        http_response_code(403);
        die('A tua licença Basic não inclui ficheiro WAV. <a href="index.php">Voltar ao catálogo</a>');
    }
    if ($type === 'stems' && in_array($licenseType, ['basic', 'premium'])) {
        http_response_code(403);
        die('A tua licença não inclui stems. Precisas da Licença Ilimitada. <a href="index.php">Voltar ao catálogo</a>');
    }
}

// Buscar ficheiro
$stmt = $conn->prepare('SELECT title, file_path, stems_path FROM beats WHERE id = ?');
$stmt->bind_param('i', $beatId);
$stmt->execute();
$title     = '';
$filePath  = '';
$stemsPath = '';
$stmt->bind_result($title, $filePath, $stemsPath);
$found = $stmt->fetch();
$stmt->close();

if (!$found) {
    http_response_code(404);
    die('Beat não encontrado.');
}

// Determinar qual ficheiro servir
$realPath   = null;
$mimeType   = 'application/octet-stream';
$fileExt    = 'mp3';

if ($type === 'stems') {
    // Stems ZIP
    if (empty($stemsPath)) {
        // Fallback: usar stems.zip global
        $globalStems = __DIR__ . '/stems.zip';
        if (file_exists($globalStems)) {
            $realPath = $globalStems;
        } else {
            http_response_code(404);
            die('Ficheiro de stems não encontrado.');
        }
    } else {
        $realPath = realpath(__DIR__ . '/' . $stemsPath);
    }
    $mimeType = 'application/zip';
    $fileExt  = 'zip';

} elseif ($type === 'wav') {
    // Tentar WAV com mesmo nome base do MP3
    $mp3Base  = preg_replace('/\.mp3$/i', '', $filePath);
    $wavTry   = __DIR__ . '/' . $mp3Base . '.wav';
    // Também tentar na pasta beats/ com mesmo title slug
    $titleSlug = preg_replace('/[^a-z0-9_-]/', '_', strtolower($title));
    $wavTry2   = __DIR__ . '/beats/' . $titleSlug . '.wav';

    if (file_exists($wavTry)) {
        $realPath = realpath($wavTry);
    } elseif (file_exists($wavTry2)) {
        $realPath = realpath($wavTry2);
    } else {
        // Fallback: tentar qualquer .wav na pasta beats/ com nome semelhante
        $wavFiles = glob(__DIR__ . '/beats/*.wav');
        foreach ($wavFiles as $wf) {
            if (stripos(basename($wf), $titleSlug) !== false) {
                $realPath = realpath($wf);
                break;
            }
        }
    }

    if (!$realPath || !file_exists($realPath)) {
        http_response_code(404);
        die('Ficheiro WAV não encontrado no servidor. Contacta o suporte.');
    }
    $mimeType = 'audio/wav';
    $fileExt  = 'wav';

} else {
    // MP3
    $realPath = realpath(__DIR__ . '/' . $filePath);
    $allowed  = realpath(__DIR__ . '/beats');
    if ($realPath === false || strpos($realPath, $allowed) !== 0 || !file_exists($realPath)) {
        http_response_code(404);
        die('Ficheiro não encontrado no servidor.');
    }
    $mimeType = 'audio/mpeg';
    $fileExt  = 'mp3';
}

// Verificação de segurança de caminho
$allowedDir = realpath(__DIR__);
if ($realPath === false || strpos($realPath, $allowedDir) !== 0 || !file_exists($realPath)) {
    http_response_code(404);
    die('Ficheiro não encontrado.');
}

// Log de download (só mp3 conta)
if ($type === 'mp3') {
    $conn->query("UPDATE beats SET download_cnt = download_cnt + 1 WHERE id = $beatId");
    $log = $conn->prepare('INSERT INTO download_log (beat_id, user_id) VALUES (?, ?)');
    $log->bind_param('ii', $beatId, $uid);
    $log->execute();
    $log->close();
}

// Servir ficheiro
$safeName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $title) . '.' . $fileExt;
header('Content-Description: File Transfer');
header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="' . $safeName . '"');
header('Content-Transfer-Encoding: binary');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($realPath));
ob_clean(); flush();
readfile($realPath);
exit;