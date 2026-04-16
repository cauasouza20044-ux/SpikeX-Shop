<?php
session_start();
require 'db.php';

$logado = !empty($_SESSION['logado']);
$email  = $_SESSION['email'] ?? '';
$uid    = $_SESSION['uid'] ?? 0;

$isAdmin    = false;
$username   = '';
$avatarPath = '';
if ($logado && $uid) {
    $r = $conn->query("SELECT is_admin, username, avatar_path FROM users WHERE id = " . intval($uid));
    if ($r) {
        $row        = $r->fetch_assoc();
        $isAdmin    = !empty($row['is_admin']);
        $username   = $row['username'] ?? '';
        $avatarPath = $row['avatar_path'] ?? '';
        if (!$username) $username = explode('@', $email)[0];
    }
}

// Buscar apenas beats do admin/SpikeX
$spikexRow = $conn->query("SELECT id FROM users WHERE is_admin = 1 ORDER BY id ASC LIMIT 1");
$spikexId  = $spikexRow ? (int)($spikexRow->fetch_assoc()['id'] ?? 0) : 0;

$beats = [];
$res = $conn->query("
    SELECT id, title, file_path, price, image_path, bpm, genre, uploaded_by 
    FROM beats 
    WHERE uploaded_by = $spikexId OR uploaded_by IS NULL
    ORDER BY id DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $row['author'] = 'SpikeX';
        $beats[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>SpikeX Shop</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<!-- HEADER -->
<div class="header">
    <div class="header-left">
        <img src="image/logo.png" alt="SpikeX" class="header-logo-img">
        <h2 class="header-title">SpikeX Shop</h2>
    </div>
    <div class="header-buttons">
        <?php if ($isAdmin): ?>
            <a href="upload.php">
                <button class="btn-upload">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    Upload Beat
                </button>
            </a>
        <?php endif; ?>
        <?php if ($logado): ?>
            <a href="profile.php" class="user-info user-info--link">
                <img class="header-avatar"
                     src="<?= $avatarPath ? htmlspecialchars($avatarPath) : 'image/default_avatar.png' ?>"
                     alt="avatar"
                     onerror="this.src='image/default_avatar.png'">
                <span><?= htmlspecialchars($username ?: explode('@',$email)[0]) ?></span>
            </a>
            <a href="logout.php">
                <button class="btn-logout">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    Sair
                </button>
            </a>
        <?php else: ?>
            <button onclick="openLogin()">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                Login
            </button>
        <?php endif; ?>
        <button class="btn-cart" onclick="openCart()">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            Carrinho
            <span class="cart-count" id="cartCount">0</span>
        </button>
    </div>
</div>

<!-- WELCOME BANNER -->
<div class="welcome-banner">
    <?php if ($logado): ?>
        <span>👋 Bem-vindo de volta, <strong><?= htmlspecialchars($username ?: explode('@',$email)[0]) ?></strong>! Explora os beats mais frescos abaixo.</span>
    <?php else: ?>
        <span>🎧 Bem-vindo à <strong>SpikeX</strong> — descobre, ouve e compra os melhores beats.</span>
    <?php endif; ?>
</div>

<!-- SEARCH -->
<div class="search-bar">
    <input type="text" id="searchInput" placeholder="Pesquisar beats..." oninput="filterBeats()">
    <button onclick="filterBeats()">Pesquisar</button>
</div>

<!-- BEATS SECTION -->
<div class="beats-section">
    <div class="beats-container" id="beatsContainer">
        <?php if (!empty($beats)): ?>
            <?php foreach ($beats as $index => $beat):
                $imagePath      = !empty($beat['image_path']) ? htmlspecialchars($beat['image_path']) : ('image/default' . (($index % 5) + 1) . '.jpg');
                $priceFormatted = number_format((float)$beat['price'], 2, '.', '');
                $bpm            = !empty($beat['bpm']) ? intval($beat['bpm']) : 0;
                $genre          = $beat['genre'] ?? '';
            ?>
            <div class="beat"
                 data-id="<?= $beat['id'] ?>"
                 data-src="<?= htmlspecialchars($beat['file_path']) ?>"
                 data-title="<?= htmlspecialchars($beat['title']) ?>"
                 data-author="SpikeX"
                 data-image="<?= $imagePath ?>"
                 data-price="<?= $priceFormatted ?>"
                 data-bpm="<?= $bpm ?>"
                 onclick="playBeat(this)">
                <img src="<?= $imagePath ?>" alt="<?= htmlspecialchars($beat['title']) ?>">
                <?php if ($bpm > 0): ?>
                    <div class="beat-bpm-badge"><?= $bpm ?> BPM</div>
                <?php endif; ?>
                <h3><?= htmlspecialchars($beat['title']) ?></h3>
                <p>SpikeX</p>
                <?php if ($genre): ?>
                    <span class="beat-genre-badge"><?= htmlspecialchars($genre) ?></span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p style="text-align:center;color:#666;grid-column:1/-1;">Nenhum beat disponível ainda.</p>
        <?php endif; ?>
    </div>
</div>

<!-- LICENÇAS -->
<div class="licenses-section">
    <div class="licenses-header">
        <h2 class="licenses-title">Licenças Disponíveis</h2>
        <p class="licenses-subtitle">Escolhe o plano que melhor se adapta ao teu projeto</p>
    </div>
    <div class="licenses-grid">
        <div class="license-card">
            <div class="license-badge">Popular</div>
            <div class="license-icon">🎵</div>
            <h3 class="license-name">Licença Premium (WAV)</h3>
            <div class="license-price">€60</div>
            <ul class="license-features">
                <li><span class="feat-icon">✔</span> Ficheiros WAV + MP3</li>
                <li><span class="feat-icon">✔</span> <strong>200 downloads</strong></li>
                <li><span class="feat-icon">✔</span> <strong>20.000 streams</strong> monetizados</li>
                <li><span class="feat-icon">✔</span> <strong>2 estações</strong> de rádio</li>
                <li><span class="feat-icon">✔</span> <strong>1 vídeo</strong> (até 5 min)</li>
                <li><span class="feat-icon">✔</span> Atuações ao vivo ilimitadas</li>
                <li><span class="feat-icon">✔</span> Vigência de <strong>10 anos</strong></li>
                <li><span class="feat-icon feat-no">✖</span> Sem stems</li>
            </ul>
            <button class="license-read-btn" onclick="openLicenseModal('premium')">📄 Ler Licença Completa</button>
        </div>
        <div class="license-card license-card--featured">
            <div class="license-badge license-badge--gold">Melhor Valor</div>
            <div class="license-icon">🚀</div>
            <h3 class="license-name">Licença Ilimitada</h3>
            <div class="license-price">€130</div>
            <ul class="license-features">
                <li><span class="feat-icon">✔</span> WAV + MP3 + <strong>Stems</strong></li>
                <li><span class="feat-icon">✔</span> Downloads <strong>Ilimitados</strong></li>
                <li><span class="feat-icon">✔</span> Streams <strong>Ilimitados</strong></li>
                <li><span class="feat-icon">✔</span> Rádio <strong>Ilimitada</strong></li>
                <li><span class="feat-icon">✔</span> Vídeos <strong>Ilimitados</strong></li>
                <li><span class="feat-icon">✔</span> Atuações ilimitadas</li>
                <li><span class="feat-icon">✔</span> Vigência de <strong>10 anos</strong></li>
                <li><span class="feat-icon">✔</span> <strong>Faixas stem</strong> incluídas</li>
            </ul>
            <button class="license-read-btn license-read-btn--gold" onclick="openLicenseModal('unlimited')">📄 Ler Licença Completa</button>
        </div>
    </div>
</div>

<!-- CARROSSEL -->
<div class="discovery-section">
    <div class="carousel-track-wrapper">
        <div class="carousel-track" id="carouselTrack">
            <div class="carousel-slide"><div class="carousel-content"><span class="carousel-tag">Descobre</span><h3>Encontra o teu som perfeito</h3><p>Beats exclusivos criados por SpikeX, prontos para o teu próximo projeto.</p></div><div class="carousel-visual">🎧</div></div>
            <div class="carousel-slide"><div class="carousel-content"><span class="carousel-tag">Cria</span><h3>Do beat ao hit em minutos</h3><p>Baixa, produz e lança. Com os nossos beats licenciados podes distribuir nas principais plataformas imediatamente.</p></div><div class="carousel-visual">🎤</div></div>
            <div class="carousel-slide"><div class="carousel-content"><span class="carousel-tag">Cresce</span><h3>A tua música, nas tuas regras</h3><p>Licenças claras, sem surpresas. Desde o Spotify ao YouTube, distribui com total confiança.</p></div><div class="carousel-visual">📈</div></div>
            <div class="carousel-slide"><div class="carousel-content"><span class="carousel-tag">Qualidade</span><h3>Beats exclusivos SpikeX</h3><p>Cada beat é produzido com dedicação e qualidade profissional. O teu próximo hit começa aqui.</p></div><div class="carousel-visual">🎛️</div></div>
        </div>
    </div>
    <div class="carousel-dots" id="carouselDots"></div>
    <div class="carousel-nav">
        <button class="carousel-btn" onclick="prevSlide()">‹</button>
        <button class="carousel-btn" onclick="nextSlide()">›</button>
    </div>
</div>

<!-- PLAYER -->
<div id="player" class="player hidden">
    <canvas id="waveformCanvas" class="waveform-canvas"></canvas>
    <div class="player-progress">
        <span class="player-time" id="timeElapsed">0:00</span>
        <input type="range" id="progressBar" class="progress-bar" min="0" max="100" step="0.1" value="0" oninput="seekTo(this.value)">
        <span class="player-time" id="timeDuration">0:00</span>
    </div>
    <div class="player-inner">
        <div class="player-left">
            <img id="cover" src="image/default1.jpg" alt="cover">
            <div class="player-info">
                <h4 id="title">Nome</h4>
                <p id="author">Autor</p>
                <span id="bpmBadge" class="player-bpm" style="display:none"></span>
            </div>
        </div>
        <div class="player-center">
            <button onclick="prevBeat()">⏮</button>
            <button onclick="togglePlay()" id="playBtn">▶️</button>
            <button onclick="nextBeat()">⏭</button>
        </div>
        <div class="player-right">
            <span id="price" class="price">€29.99</span>
            <button class="buy-btn" onclick="openLicenseChoice()">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/><line x1="12" y1="13" x2="12" y2="7"/><line x1="9" y1="10" x2="15" y2="10"/></svg>
                Comprar
            </button>
            <input type="range" id="volume" min="0" max="1" step="0.01" value="1" oninput="setVolume(this.value)">
        </div>
    </div>
    <audio id="audio"></audio>
</div>

<!-- LOGIN MODAL -->
<div class="modal-overlay" id="loginModal" onclick="closeLoginIfOutside(event)">
    <div class="modal-box">
        <button class="modal-close" onclick="closeLogin()">×</button>
        <h2>SpikeX</h2>
        <div class="modal-tabs">
            <button class="modal-tab active" onclick="switchTab('login')">Entrar</button>
            <button class="modal-tab" onclick="switchTab('register')">Cadastrar</button>
        </div>
        <div class="modal-form active" id="tabLogin">
            <div class="field"><label>E-mail</label><input type="email" id="loginEmail" placeholder="seu@email.com" oninput="clearError('loginError')"></div>
            <div class="field"><label>Senha</label><input type="password" id="loginPwd" placeholder="••••••••" oninput="clearError('loginError')" onkeydown="if(event.key==='Enter') doLogin()"></div>
            <p class="modal-error" id="loginError"></p>
            <button class="modal-submit" onclick="doLogin()">Entrar</button>
            <p style="text-align:center;color:#666;font-size:13px;margin-top:12px;">Não tens conta? <a href="#" onclick="switchTab('register');return false;" style="color:#007bff;">Cadastra-te aqui</a></p>
        </div>
        <div class="modal-form" id="tabRegister">
            <div class="field"><label>Nome de Utilizador</label><input type="text" id="regUsername" placeholder="o_teu_nome" oninput="clearError('registerError')"></div>
            <div class="field"><label>E-mail</label><input type="email" id="regEmail" placeholder="seu@email.com" oninput="clearError('registerError')"></div>
            <div class="field"><label>Senha</label><input type="password" id="regPwd" placeholder="••••••••" oninput="clearError('registerError')"></div>
            <div class="field"><label>Confirmar Senha</label><input type="password" id="regPwd2" placeholder="••••••••" oninput="clearError('registerError')" onkeydown="if(event.key==='Enter') doRegister()"></div>
            <p class="modal-error" id="registerError"></p>
            <button class="modal-submit" onclick="doRegister()">Cadastrar</button>
            <p style="text-align:center;color:#666;font-size:13px;margin-top:12px;">Já tens conta? <a href="#" onclick="switchTab('login');return false;" style="color:#007bff;">Faz login</a></p>
        </div>
    </div>
</div>

<!-- CART SIDEBAR -->
<div class="cart-overlay" id="cartOverlay" onclick="closeCart()"></div>
<div class="cart-sidebar" id="cartSidebar">
    <h3>Carrinho <button onclick="closeCart()">×</button></h3>
    <div class="cart-items" id="cartItems"><p class="cart-empty">Seu carrinho está vazio.</p></div>
    <div class="cart-footer">
        <div class="cart-total"><span>Total</span><span id="cartTotal">€0.00</span></div>
        <button class="cart-checkout-btn" onclick="checkout()">Finalizar Compra</button>
    </div>
</div>

<!-- POPUP LICENÇA COMPLETA -->
<div class="modal-overlay" id="licenseModal" onclick="closeLicenseIfOutside(event)">
    <div class="modal-box license-modal-box">
        <button class="modal-close" onclick="closeLicenseModal()">×</button>
        <div id="licenseModalContent"></div>
    </div>
</div>

<!-- POPUP ESCOLHA DE LICENÇA -->
<div class="modal-overlay" id="licenseChoiceModal" onclick="closeLicenseChoiceIfOutside(event)">
    <div class="modal-box license-choice-box">
        <button class="modal-close" onclick="closeLicenseChoiceModal()">×</button>
        <div class="lc-header">
            <h2>Escolhe a tua Licença</h2>
            <p id="lcBeatTitle" class="lc-beat-name"></p>
        </div>
        <div class="lc-options">
            <div class="lc-card" onclick="selectLicense('basic')">
                <div class="lc-card-top">
                    <span class="lc-icon">🎶</span>
                    <div><h3>Basic (MP3)</h3><p class="lc-desc">Uso pessoal / Mixtape</p></div>
                    <span class="lc-price" id="lcBasicPrice">€0.00</span>
                </div>
                <ul class="lc-feats">
                    <li>✔ Ficheiro MP3</li>
                    <li>✔ Uso pessoal / Mixtape gratuita</li>
                    <li>✖ Sem distribuição comercial</li>
                    <li>✖ Sem vídeo monetizado</li>
                </ul>
            </div>
            <div class="lc-card lc-card--mid" onclick="selectLicense('premium')">
                <div class="lc-badge-top">Popular</div>
                <div class="lc-card-top">
                    <span class="lc-icon">🎵</span>
                    <div><h3>Premium (WAV)</h3><p class="lc-desc">Distribuição limitada</p></div>
                    <span class="lc-price lc-price--blue">€60</span>
                </div>
                <ul class="lc-feats">
                    <li>✔ WAV + MP3</li>
                    <li>✔ 200 downloads / 20k streams</li>
                    <li>✔ 1 vídeo audiovisual</li>
                    <li>✔ 2 estações de rádio</li>
                </ul>
            </div>
            <div class="lc-card lc-card--top" onclick="selectLicense('unlimited')">
                <div class="lc-badge-top lc-badge--gold">Melhor Valor</div>
                <div class="lc-card-top">
                    <span class="lc-icon">🚀</span>
                    <div><h3>Ilimitada</h3><p class="lc-desc">Total + Stems</p></div>
                    <span class="lc-price lc-price--gold">€130</span>
                </div>
                <ul class="lc-feats">
                    <li>✔ WAV + MP3 + Stems</li>
                    <li>✔ Downloads ilimitados</li>
                    <li>✔ Streams ilimitados</li>
                    <li>✔ Vídeos ilimitados</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<script src="js/player.js"></script>
<script>
const IS_LOGADO = <?= $logado ? 'true' : 'false' ?>;

/* 
   WAVEFORM
*/
let audioCtx = null, analyser = null, waveSource = null, waveAnimId = null;
const wCanvas = document.getElementById('waveformCanvas');
const wCtx    = wCanvas.getContext('2d');

function initAudioCtx() {
    if (audioCtx) return;
    const audioEl = document.getElementById('audio');
    audioCtx  = new (window.AudioContext || window.webkitAudioContext)();
    analyser  = audioCtx.createAnalyser();
    analyser.fftSize = 512;
    analyser.smoothingTimeConstant = 0.80;
    waveSource = audioCtx.createMediaElementSource(audioEl);
    waveSource.connect(analyser);
    analyser.connect(audioCtx.destination);
}

function resizeWave() {
    wCanvas.width  = wCanvas.offsetWidth  || wCanvas.parentElement.offsetWidth;
    wCanvas.height = wCanvas.offsetHeight || 48;
}

function drawWave() {
    resizeWave();
    const W = wCanvas.width, H = wCanvas.height;
    const bufLen  = analyser.frequencyBinCount;
    const dataArr = new Uint8Array(bufLen);
    analyser.getByteFrequencyData(dataArr);
    wCtx.clearRect(0, 0, W, H);
    const barW = (W / bufLen) * 2.5;
    let x = 0;
    for (let i = 0; i < bufLen; i++) {
        const v     = dataArr[i] / 255;
        const barH  = v * H * 0.92;
        const alpha = 0.35 + v * 0.65;
        const r = Math.round(0   + v * 30);
        const g = Math.round(123 + v * 80);
        const b = 255;
        wCtx.fillStyle = `rgba(${r},${g},${b},${alpha})`;
        wCtx.fillRect(x, H - barH, Math.max(barW - 1, 1), barH);
        x += barW;
    }
    waveAnimId = requestAnimationFrame(drawWave);
}

function startWave() {
    initAudioCtx();
    if (audioCtx.state === 'suspended') audioCtx.resume();
    cancelAnimationFrame(waveAnimId);
    drawWave();
}
function stopWave() {
    cancelAnimationFrame(waveAnimId);
    resizeWave();
    wCtx.clearRect(0, 0, wCanvas.width, wCanvas.height);
}

document.getElementById('audio').addEventListener('play',  startWave);
document.getElementById('audio').addEventListener('pause', stopWave);
document.getElementById('audio').addEventListener('ended', stopWave);
window.addEventListener('resize', resizeWave);

/* 
   PATCH playBeat
*/
const _origPlayBeat = window.playBeat;
window.playBeat = function(el) {
    _origPlayBeat(el);
    const bpm   = el.dataset.bpm;
    const badge = document.getElementById('bpmBadge');
    if (bpm && bpm !== '0') {
        badge.textContent   = bpm + ' BPM';
        badge.style.display = 'inline-block';
    } else {
        badge.style.display = 'none';
    }
    startWave();
};

/* 
   LOGIN / REGISTER
*/
function openLogin()  { document.getElementById('loginModal').classList.add('active'); }
function closeLogin() { document.getElementById('loginModal').classList.remove('active'); }
function closeLoginIfOutside(e) { if(e.target===document.getElementById('loginModal')) closeLogin(); }
function switchTab(tab) {
    document.querySelectorAll('.modal-tab').forEach((t,i)=>t.classList.toggle('active',tab==='login'?i===0:i===1));
    document.getElementById('tabLogin').classList.toggle('active',tab==='login');
    document.getElementById('tabRegister').classList.toggle('active',tab==='register');
    clearError('loginError'); clearError('registerError');
}
function clearError(id) { document.getElementById(id).textContent=''; }
function showError(id,msg) { document.getElementById(id).textContent=msg; }

async function doLogin() {
    const email=document.getElementById('loginEmail').value.trim();
    const pwd=document.getElementById('loginPwd').value;
    if(!email){showError('loginError','⚠️ Introduz o teu e-mail.');return;}
    if(!pwd)  {showError('loginError','⚠️ Introduz a tua senha.');return;}
    const btn=document.querySelector('#tabLogin .modal-submit');
    btn.textContent='A entrar...'; btn.disabled=true;
    try{
        const fd=new FormData(); fd.append('email',email); fd.append('password',pwd); fd.append('ajax','1');
        const res=await fetch('login.php',{method:'POST',body:fd});
        const data=await res.json();
        if(data.ok){location.reload();}
        else{
            if(data.suggest_register){
                document.getElementById('loginError').innerHTML='⚠️ '+data.error+' — <a href="#" onclick="switchTab(\'register\');return false;" style="color:#007bff;">Criar conta</a>';
            }else{showError('loginError','⚠️ '+data.error);}
        }
    }catch(e){showError('loginError','⚠️ Erro de ligação.');}
    btn.textContent='Entrar'; btn.disabled=false;
}

async function doRegister() {
    const uname=document.getElementById('regUsername').value.trim();
    const email=document.getElementById('regEmail').value.trim();
    const pwd=document.getElementById('regPwd').value;
    const pwd2=document.getElementById('regPwd2').value;
    if(!uname){showError('registerError','⚠️ Introduz um nome de utilizador.');return;}
    if(!email){showError('registerError','⚠️ Introduz o teu e-mail.');return;}
    if(!pwd)  {showError('registerError','⚠️ Introduz uma senha.');return;}
    if(pwd.length<6){showError('registerError','⚠️ Mínimo 6 caracteres.');return;}
    if(pwd!==pwd2)  {showError('registerError','⚠️ As senhas não coincidem.');return;}
    const btn=document.querySelector('#tabRegister .modal-submit');
    btn.textContent='A criar conta...'; btn.disabled=true;
    try{
        const fd=new FormData(); fd.append('username',uname); fd.append('email',email); fd.append('pwd',pwd); fd.append('pwd2',pwd2); fd.append('ajax','1');
        const res=await fetch('register.php',{method:'POST',body:fd});
        const data=await res.json();
        if(data.ok){location.reload();}
        else{showError('registerError','⚠️ '+data.error);}
    }catch(e){showError('registerError','⚠️ Erro de ligação.');}
    btn.textContent='Cadastrar'; btn.disabled=false;
}

/* 
   LICENSE CHOICE POPUP
*/
let currentBeat = null;

function openLicenseChoice() {
    const activeBeat = document.querySelector('.beat.active');
    if (!activeBeat) return;
    currentBeat = { id: activeBeat.dataset.id, title: activeBeat.dataset.title, price: activeBeat.dataset.price, image: activeBeat.dataset.image };
    document.getElementById('lcBeatTitle').textContent = '🎵 ' + currentBeat.title;
    document.getElementById('lcBasicPrice').textContent = '€' + parseFloat(currentBeat.price).toFixed(2);
    document.getElementById('licenseChoiceModal').classList.add('active');
}
function closeLicenseChoiceModal() { document.getElementById('licenseChoiceModal').classList.remove('active'); }
function closeLicenseChoiceIfOutside(e) { if(e.target===document.getElementById('licenseChoiceModal')) closeLicenseChoiceModal(); }

function selectLicense(type) {
    if (!currentBeat) return;
    closeLicenseChoiceModal();
    let price = parseFloat(currentBeat.price);
    let label = 'Basic MP3';
    if (type==='premium')   { price=60;  label='Premium WAV'; }
    if (type==='unlimited') { price=130; label='Ilimitada'; }
    const item = {
        id: currentBeat.id+'_'+type,
        beatId: currentBeat.id,
        title: currentBeat.title+' — '+label,
        price, image: currentBeat.image,
        license: type
    };
    if (cart.find(i=>i.id===item.id)) { openCart(); return; }
    cart.push(item); saveCart(); updateCartCount(); openCart();
}

/* 
   LICENSE INFO POPUP
*/
const licenseData = {
    premium:{title:'📄 Licença Premium (WAV)',price:'€60,00',sections:[
        {heading:'Entrega',text:'WAV e MP3 de alta qualidade por e-mail após pagamento.'},
        {heading:'Vigência',text:'10 anos a partir da data de compra.'},
        {heading:'Utilização',text:'1 nova música. Fins promocionais, single, mixtape, EP/álbum gratuito e streaming não monetizado.'},
        {heading:'Atuações ao Vivo',text:'Ilimitadas (lucrativas e não lucrativas). Até 2 estações de rádio.'},
        {heading:'Vídeo',text:'1 vídeo com até 5 minutos. Pode ser transmitido em televisão e/ou qualquer plataforma online.'},
        {heading:'Vendas & Streams',text:'200 downloads. 20.000 streams de áudio monetizados. 20.000 streams de vídeo monetizados. Downloads gratuitos ilimitados.'},
        {heading:'Royalties',text:'Sem royalties ao produtor (exceto royalties mecânicos à taxa estatutária de 100%).'},
        {heading:'Créditos',text:'Crédito obrigatório: "Produced by SpikeX". Composição partilhada 50/50.'},
        {heading:'Restrições',text:'Direitos intransmissíveis. Proibido registar em sistemas de identificação de conteúdo (TuneCore, CDBaby, etc.).'}
    ]},
    unlimited:{title:'🚀 Licença Ilimitada',price:'€130,00',sections:[
        {heading:'Entrega',text:'WAV, MP3 e Stems (faixas separadas) por e-mail após pagamento.'},
        {heading:'Vigência',text:'10 anos a partir da data de compra.'},
        {heading:'Utilização',text:'1 nova música com total liberdade criativa.'},
        {heading:'Atuações ao Vivo',text:'Ilimitadas. Estações de rádio ilimitadas.'},
        {heading:'Vídeo',text:'Vídeos ilimitados (cada um até 5 min) em qualquer plataforma.'},
        {heading:'Vendas & Streams',text:'Downloads físicos e digitais ilimitados. Streams de áudio e vídeo monetizados ilimitados.'},
        {heading:'Royalties',text:'Sem royalties ao produtor (exceto royalties mecânicos à taxa estatutária de 100%).'},
        {heading:'Créditos',text:'Crédito obrigatório: "Produced by SpikeX". Composição partilhada 50/50.'},
        {heading:'Restrições',text:'Direitos intransmissíveis. Proibido registar em sistemas de identificação de conteúdo (TuneCore, CDBaby, etc.).'}
    ]}
};

function openLicenseModal(type) {
    const d=licenseData[type];
    let html=`<div><h2 class="license-modal-title">${d.title}</h2><div class="license-modal-price">Taxa de Licença: <strong>${d.price}</strong></div><div class="license-modal-sections">`;
    d.sections.forEach(s=>{ html+=`<div class="license-section-item"><h4>${s.heading}</h4><p>${s.text}</p></div>`; });
    html+=`</div><p class="license-modal-disclaimer">Esta é uma licença não exclusiva. O produtor pode licenciar o mesmo beat a outros artistas. Ao efetuar o pagamento, o licenciado aceita todos os termos e condições.</p></div>`;
    document.getElementById('licenseModalContent').innerHTML=html;
    document.getElementById('licenseModal').classList.add('active');
}
function closeLicenseModal() { document.getElementById('licenseModal').classList.remove('active'); }
function closeLicenseIfOutside(e) { if(e.target===document.getElementById('licenseModal')) closeLicenseModal(); }

/* 
   CART
*/
let cart=JSON.parse(localStorage.getItem('spikex_cart')||'[]');
function saveCart(){localStorage.setItem('spikex_cart',JSON.stringify(cart));}
function openCart(){document.getElementById('cartSidebar').classList.add('open');document.getElementById('cartOverlay').classList.add('active');renderCart();}
function closeCart(){document.getElementById('cartSidebar').classList.remove('open');document.getElementById('cartOverlay').classList.remove('active');}
function removeFromCart(idx){cart.splice(idx,1);saveCart();updateCartCount();renderCart();}
function updateCartCount(){document.getElementById('cartCount').textContent=cart.length;}
function renderCart(){
    const el=document.getElementById('cartItems');
    if(!cart.length){el.innerHTML='<p class="cart-empty">Seu carrinho está vazio.</p>';document.getElementById('cartTotal').textContent='€0.00';return;}
    let total=0;
    el.innerHTML=cart.map((item,i)=>{total+=item.price;return`<div class="cart-item"><img src="${item.image}" alt="${item.title}"><div class="cart-item-info"><h4>${item.title}</h4><p>€${item.price.toFixed(2)}</p></div><button class="cart-item-remove" onclick="removeFromCart(${i})">×</button></div>`;}).join('');
    document.getElementById('cartTotal').textContent='€'+total.toFixed(2);
}
function checkout(){
    if(!cart.length)return;
    if(!IS_LOGADO){closeCart();openLogin();return;}
    const items = cart.map(i => i.beatId+'|'+(i.license||'basic')).join(',');
    window.location.href='checkout.php?items='+encodeURIComponent(items);
}

/* 
   SEARCH
*/
function filterBeats(){
    const q=document.getElementById('searchInput').value.toLowerCase();
    document.querySelectorAll('.beat').forEach(b=>{b.style.display=b.dataset.title.toLowerCase().includes(q)?'':'none';});
}

/* 
   CARROSEL
*/
let currentSlide=0;
const slides=document.querySelectorAll('.carousel-slide');
const dotsEl=document.getElementById('carouselDots');
let autoSlide;
function buildDots(){slides.forEach((_,i)=>{const d=document.createElement('button');d.className='carousel-dot'+(i===0?' active':'');d.onclick=()=>goToSlide(i);dotsEl.appendChild(d);});}
function goToSlide(n){currentSlide=(n+slides.length)%slides.length;document.getElementById('carouselTrack').style.transform=`translateX(-${currentSlide*100}%)`;document.querySelectorAll('.carousel-dot').forEach((d,i)=>d.classList.toggle('active',i===currentSlide));}
function nextSlide(){goToSlide(currentSlide+1);resetAuto();}
function prevSlide(){goToSlide(currentSlide-1);resetAuto();}
function resetAuto(){clearInterval(autoSlide);autoSlide=setInterval(()=>goToSlide(currentSlide+1),5000);}
buildDots(); resetAuto();
updateCartCount();
</script>
</body>
</html>