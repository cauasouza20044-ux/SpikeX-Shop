<?php
session_start();
require 'db.php';

$isAjax = !empty($_POST['ajax']);

if (empty($_SESSION['uid'])) {
    if ($isAjax) { echo json_encode(['ok'=>false,'error'=>'Não estás autenticado.']); exit; }
    header('Location: login.php');
    exit;
}

$uid = intval($_SESSION['uid']);

$r = $conn->query("SELECT is_admin FROM users WHERE id = $uid");
$row = $r ? $r->fetch_assoc() : null;
$isAdmin = !empty($row['is_admin']);

if (!$isAdmin) {
    if ($isAjax) { echo json_encode(['ok'=>false,'error'=>'Acesso negado.']); exit; }
    header('Location: index.php');
    exit;
}

$msg = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $price = number_format((float)($_POST['price'] ?? 0), 2, '.', '');
    $bpm   = intval($_POST['bpm'] ?? 0);
    if ($bpm < 40 || $bpm > 300) $bpm = 0;

    if ($title === '') {
        $err = 'O título é obrigatório.';
    } elseif (!isset($_FILES['beat']) || $_FILES['beat']['error'] !== UPLOAD_ERR_OK) {
        $err = 'Seleciona um ficheiro MP3.';
    } elseif (!isset($_FILES['stems']) || $_FILES['stems']['error'] !== UPLOAD_ERR_OK) {
        $err = 'Seleciona o ficheiro de stems (ZIP).';
    } else {
        $ftype   = mime_content_type($_FILES['beat']['tmp_name']);
        $allowed = ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg', 'audio/mpeg3'];

        if (!in_array($ftype, $allowed)) {
            $err = 'Formato não permitido. Apenas MP3.';
        } elseif ($_FILES['beat']['size'] > 20 * 1024 * 1024) {
            $err = 'Ficheiro MP3 maior que 20 MB.';
        } else {
            $stemsExt = strtolower(pathinfo($_FILES['stems']['name'], PATHINFO_EXTENSION));
            if ($stemsExt !== 'zip') {
                $err = 'O ficheiro de stems deve ser ZIP.';
            } elseif ($_FILES['stems']['size'] > 200 * 1024 * 1024) {
                $err = 'Ficheiro de stems maior que 200 MB.';
            } else {
                $safeName  = preg_replace('/[^a-z0-9_-]/', '_', strtolower($title)) . '_' . uniqid();
                $audioName = $safeName . '.mp3';
                $destDir   = __DIR__ . '/beats/';
                if (!is_dir($destDir)) mkdir($destDir, 0755, true);
                $audioPath = 'beats/' . $audioName;

                $coverPath = '';
                if (!empty($_FILES['cover']) && $_FILES['cover']['error'] === UPLOAD_ERR_OK) {
                    $coverExt = strtolower(pathinfo($_FILES['cover']['name'], PATHINFO_EXTENSION));
                    if (in_array($coverExt, ['jpg', 'jpeg', 'png', 'webp'])) {
                        $coverName = $safeName . '.' . $coverExt;
                        $coverDir  = __DIR__ . '/image/';
                        if (!is_dir($coverDir)) mkdir($coverDir, 0755, true);
                        if (move_uploaded_file($_FILES['cover']['tmp_name'], $coverDir . $coverName)) {
                            $coverPath = 'image/' . $coverName;
                        }
                    }
                }

                $stemsName = $safeName . '_stems.zip';
                $stemsDir  = __DIR__ . '/stems/';
                if (!is_dir($stemsDir)) mkdir($stemsDir, 0755, true);
                $stemsPath = '';
                if (move_uploaded_file($_FILES['stems']['tmp_name'], $stemsDir . $stemsName)) {
                    $stemsPath = 'stems/' . $stemsName;
                } else {
                    $err = 'Erro ao guardar os stems.';
                }

                if (!isset($err)) {
                    if (move_uploaded_file($_FILES['beat']['tmp_name'], $destDir . $audioName)) {
                        $colBpm   = $conn->query("SHOW COLUMNS FROM beats LIKE 'bpm'");
                        $hasBpm   = $colBpm && $colBpm->num_rows > 0;
                        $colStems = $conn->query("SHOW COLUMNS FROM beats LIKE 'stems_path'");
                        $hasStems = $colStems && $colStems->num_rows > 0;

                        if ($hasBpm && $hasStems) {
                            $stmt = $conn->prepare('INSERT INTO beats (title, file_path, stems_path, image_path, price, bpm, uploaded_by) VALUES (?,?,?,?,?,?,?)');
                            $stmt->bind_param('ssssdii', $title, $audioPath, $stemsPath, $coverPath, $price, $bpm, $uid);
                        } elseif ($hasBpm) {
                            $stmt = $conn->prepare('INSERT INTO beats (title, file_path, image_path, price, bpm, uploaded_by) VALUES (?,?,?,?,?,?)');
                            $stmt->bind_param('sssdii', $title, $audioPath, $coverPath, $price, $bpm, $uid);
                        } else {
                            $stmt = $conn->prepare('INSERT INTO beats (title, file_path, image_path, price, uploaded_by) VALUES (?,?,?,?,?)');
                            $stmt->bind_param('sssdi', $title, $audioPath, $coverPath, $price, $uid);
                        }

                        if ($stmt->execute()) {
                            $stmt->close();
                            if ($isAjax) { echo json_encode(['ok' => true]); exit; }
                            $msg     = 'Beat enviado com sucesso!';
                            $msgType = 'success';
                        } else {
                            $stmt->close();
                            @unlink($destDir . $audioName);
                            if ($coverPath) @unlink(__DIR__ . '/' . $coverPath);
                            if ($stemsPath) @unlink(__DIR__ . '/' . $stemsPath);
                            $err = 'Erro na base de dados.';
                        }
                    } else {
                        $err = 'Erro ao mover o ficheiro MP3.';
                    }
                }
            }
        }
    }

    if (!empty($err)) {
        if ($isAjax) { echo json_encode(['ok' => false, 'error' => $err]); exit; }
        $msg     = $err;
        $msgType = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Upload Beat – SpikeX</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .upload-page {
            min-height: calc(100vh - 70px);
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 40px 20px 80px;
        }
        .upload-card {
            background: #0d0d0d;
            border: 1px solid #222;
            border-radius: 16px;
            padding: 40px 36px;
            width: 100%;
            max-width: 500px;
        }
        .upload-card h2 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 30px; letter-spacing: 3px;
            margin: 0 0 6px; text-align: center; color: white;
        }
        .upload-card .subtitle {
            text-align: center; color: #555; font-size: 13px; margin-bottom: 28px;
        }
        .upload-field { display: flex; flex-direction: column; gap: 5px; margin-bottom: 18px; }
        .upload-field label {
            font-size: 11px; color: #888; font-weight: 700;
            letter-spacing: 0.8px; text-transform: uppercase;
        }
        .upload-field input[type="text"],
        .upload-field input[type="number"] {
            padding: 11px 14px;
            background: #1a1a1a; border: 1px solid #333;
            border-radius: 8px; color: white;
            font-family: 'Barlow', sans-serif; font-size: 14px;
            transition: border-color 0.2s; width: 100%; box-sizing: border-box;
        }
        .upload-field input:focus { outline: none; border-color: #007bff; }

        /* Drop zones */
        .drop-zone {
            border: 1.5px dashed #333;
            border-radius: 10px;
            padding: 22px 16px;
            display: flex; flex-direction: column;
            align-items: center; gap: 10px;
            cursor: pointer;
            transition: border-color 0.2s, background 0.2s;
            color: #555; font-size: 13px; text-align: center;
            user-select: none;
            position: relative;
        }
        .drop-zone:hover,
        .drop-zone.dragover {
            border-color: #007bff;
            background: rgba(0,123,255,0.05);
            color: #aaa;
        }
        .drop-zone.has-file {
            border-color: #28a745;
            background: rgba(40,167,69,0.06);
            color: #28a745;
        }
        .drop-zone svg { opacity: 0.45; transition: opacity 0.2s; flex-shrink: 0; }
        .drop-zone:hover svg, .drop-zone.has-file svg, .drop-zone.dragover svg { opacity: 1; }
        .drop-zone small { font-size: 11px; color: #444; }

        .upload-msg {
            padding: 10px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 18px;
        }
        .upload-msg--success { background: rgba(40,167,69,0.1); border: 1px solid rgba(40,167,69,0.3); color: #28a745; }
        .upload-msg--error   { background: rgba(255,77,77,0.1); border: 1px solid rgba(255,77,77,0.3); color: #ff4d4d; }

        .upload-submit {
            width: 100%; padding: 13px;
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: white; border: none; border-radius: 8px;
            font-family: 'Barlow', sans-serif; font-size: 15px; font-weight: 700;
            cursor: pointer; margin-top: 8px;
            transition: opacity 0.2s;
            box-shadow: 0 4px 16px rgba(0,123,255,0.25);
        }
        .upload-submit:hover { opacity: 0.88; }
        .upload-submit:disabled { opacity: 0.5; cursor: not-allowed; }
    </style>
</head>
<body>

<!-- HEADER -->
<div class="header">
    <div class="header-left">
        <img src="image/logo.png" alt="SpikeX" class="header-logo-img">
        <h2 class="header-title">SpikeX Shop</h2>
    </div>
    <div class="header-buttons">
        <a href="index.php"><button>← Catálogo</button></a>
    </div>
</div>

<div class="upload-page">
    <div class="upload-card">
        <h2>Upload Beat</h2>
        <p class="subtitle">Adiciona um novo beat ao catálogo SpikeX</p>

        <?php if ($msg): ?>
            <div class="upload-msg upload-msg--<?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="uploadForm">

            <div class="upload-field">
                <label>Título do Beat *</label>
                <input type="text" name="title" placeholder="Ex: Dark Trap Vol.1" required>
            </div>

            <div class="upload-field">
                <label>Preço (€) *</label>
                <input type="number" step="0.01" min="0" name="price" placeholder="29.99" required>
            </div>

            <div class="upload-field">
                <label>BPM (opcional)</label>
                <input type="number" min="40" max="300" name="bpm" placeholder="140">
            </div>

            <!-- MP3 drop zone -->
            <div class="upload-field">
                <label>Ficheiro de Áudio (MP3 — máx. 20MB) *</label>
                <div class="drop-zone" id="audioZone">
                    <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                    <span id="audioZoneLabel">Clica ou arrasta o ficheiro MP3 aqui</span>
                    <small>MP3 · máx. 20 MB</small>
                </div>
                <input type="file" id="audioInput" name="beat" accept=".mp3,audio/mpeg" style="display:none" required>
            </div>

            <!-- Capa drop zone -->
            <div class="upload-field">
                <label>Capa (JPG/PNG/WEBP — opcional)</label>
                <div class="drop-zone" id="coverZone">
                    <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    <span id="coverZoneLabel">Clica ou arrasta a imagem aqui</span>
                    <small>JPG · PNG · WEBP</small>
                </div>
                <input type="file" id="coverInput" name="cover" accept=".jpg,.jpeg,.png,.webp" style="display:none">
            </div>

            <!-- Stems drop zone -->
            <div class="upload-field">
                <label>Stems (ZIP — obrigatório) *</label>
                <div class="drop-zone" id="stemsZone">
                    <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 10H3M16 2v4M8 2v4M3 6h18v16H3z"/></svg>
                    <span id="stemsZoneLabel">Clica ou arrasta o ficheiro ZIP aqui</span>
                    <small>ZIP · máx. 200 MB</small>
                </div>
                <input type="file" id="stemsInput" name="stems" accept=".zip,application/zip" style="display:none" required>
            </div>

            <p class="modal-error" id="uploadError" style="min-height:18px;"></p>
            <button type="submit" class="upload-submit" id="uploadBtn">⬆️ Publicar Beat</button>
        </form>
    </div>
</div>

<script>
/* 
   Drop zone helper — liga zone + hiddenInput
*/
function initDropZone(zoneId, inputId, labelId, emoji) {
    const zone  = document.getElementById(zoneId);
    const input = document.getElementById(inputId);
    const label = document.getElementById(labelId);

    // Clique na zone abre o file picker
    zone.addEventListener('click', () => input.click());

    // Quando ficheiro escolhido via picker
    input.addEventListener('change', () => {
        if (input.files.length) updateZone(zone, label, input.files[0], emoji);
    });

    // Drag over
    zone.addEventListener('dragover', e => {
        e.preventDefault();
        zone.classList.add('dragover');
    });
    zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));

    // Drop
    zone.addEventListener('drop', e => {
        e.preventDefault();
        zone.classList.remove('dragover');
        const file = e.dataTransfer.files[0];
        if (!file) return;
        // Injectar no input real
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        updateZone(zone, label, file, emoji);
    });
}

function updateZone(zone, label, file, emoji) {
    label.textContent = emoji + ' ' + file.name;
    zone.classList.add('has-file');
    zone.classList.remove('dragover');
}

// Inicializar as 3 zonas
initDropZone('audioZone', 'audioInput', 'audioZoneLabel', '🎵');
initDropZone('coverZone', 'coverInput', 'coverZoneLabel', '🖼️');
initDropZone('stemsZone', 'stemsInput', 'stemsZoneLabel', '📦');

/* Validação antes de submeter */
document.getElementById('uploadForm').addEventListener('submit', function(e) {
    const title = document.querySelector('input[name="title"]').value.trim();
    const price = document.querySelector('input[name="price"]').value.trim();
    const audio = document.getElementById('audioInput');
    const stems = document.getElementById('stemsInput');
    const errEl = document.getElementById('uploadError');

    if (!title)              { e.preventDefault(); errEl.textContent = '⚠️ O título é obrigatório.'; return; }
    if (!price)              { e.preventDefault(); errEl.textContent = '⚠️ O preço é obrigatório.'; return; }
    if (!audio.files.length) { e.preventDefault(); errEl.textContent = '⚠️ Seleciona um ficheiro MP3.'; return; }
    if (!stems.files.length) { e.preventDefault(); errEl.textContent = '⚠️ Seleciona o ficheiro de stems (ZIP).'; return; }

    errEl.textContent = '';
    const btn = document.getElementById('uploadBtn');
    btn.textContent = '⏳ A enviar...';
    btn.disabled = true;
});
</script>
</body>
</html>