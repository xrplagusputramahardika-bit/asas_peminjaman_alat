<?php
require_once 'config/database.php';

if (isLoggedIn()) {
    if (isAdmin() || isPetugas()) {
        header('Location: admin/dashboard.php');
        exit;
    }
    unset($_SESSION['user_id'], $_SESSION['nama'], $_SESSION['username'], $_SESSION['role']);
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    if ($username && $password) {
        $hashed = hash('sha256', $password);
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ? AND status = 'aktif'");
        $stmt->execute([$username, $hashed]);
        $user = $stmt->fetch();
        if ($user && !in_array($user['role'], ['admin', 'petugas'], true)) {
            $error = 'Akun peminjam belum memiliki halaman untuk masuk.';
        } elseif ($user) {
            $_SESSION['user_id'] = $user['id_user'];
            $_SESSION['nama']    = $user['nama_lengkap'];
            $_SESSION['username']= $user['username'];
            $_SESSION['role']    = $user['role'];
            header('Location: admin/dashboard.php');
            exit;
        } else { $error = 'Username atau password salah!'; }
    } else { $error = 'Harap isi semua field!'; }
}
if (isset($_GET['error']) && $_GET['error'] === 'unauthorized') {
    $error = 'Anda tidak memiliki akses ke halaman tersebut.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Sistem Peminjaman Alat</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
        html, body { height: 100%; }

        body {
            min-height: 100vh;
            display: flex;
            background: #F0F4FF;
            overflow: hidden;
        }

        /* ---- LEFT PANEL ---- */
        .left-panel {
            flex: 1;
            background: linear-gradient(155deg, #1E1B4B 0%, #312E81 40%, #4F46E5 70%, #6C63FF 100%);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 60px 50px;
            position: relative;
            overflow: hidden;
        }

        /* Animated blobs */
        .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: 0.35;
            animation: blobFloat 8s ease-in-out infinite;
        }
        .blob-1 { width: 400px; height: 400px; background: #818CF8; top: -100px; right: -100px; animation-delay: 0s; }
        .blob-2 { width: 300px; height: 300px; background: #38BDF8; bottom: -80px; left: -60px; animation-delay: 2s; }
        .blob-3 { width: 200px; height: 200px; background: #A78BFA; top: 40%; left: 20%; animation-delay: 4s; }

        @keyframes blobFloat {
            0%, 100% { transform: translate(0, 0) scale(1); }
            33%  { transform: translate(20px, -20px) scale(1.05); }
            66%  { transform: translate(-15px, 15px) scale(0.97); }
        }

        /* Decorative grid lines */
        .left-panel::before {
            content: '';
            position: absolute; inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,0.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.04) 1px, transparent 1px);
            background-size: 40px 40px;
        }

        .left-content { position: relative; z-index: 1; text-align: center; color: #fff; }

        .hero-icon {
            width: 90px; height: 90px;
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255,255,255,0.25);
            border-radius: 24px;
            display: flex; align-items: center; justify-content: center;
            font-size: 42px; color: #fff;
            margin: 0 auto 28px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.25), inset 0 1px 0 rgba(255,255,255,0.3);
        }

        .left-content h1 {
            font-size: 2.2rem; font-weight: 900;
            letter-spacing: -1px; line-height: 1.1;
            margin-bottom: 14px;
        }
        .left-content h1 span {
            background: linear-gradient(90deg, #A5B4FC, #7DD3FC);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .left-content p {
            font-size: 0.95rem; color: rgba(255,255,255,0.65);
            line-height: 1.6; max-width: 300px; margin: 0 auto 36px;
        }

        /* Feature pills */
        .feature-pills { display: flex; flex-direction: column; gap: 12px; }
        .pill {
            display: flex; align-items: center; gap: 12px;
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 12px; padding: 12px 16px;
            color: rgba(255,255,255,0.9);
            font-size: 0.85rem; font-weight: 500;
        }
        .pill .pill-icon {
            width: 32px; height: 32px;
            background: rgba(255,255,255,0.15);
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem; flex-shrink: 0;
        }

        /* ---- RIGHT PANEL ---- */
        .right-panel {
            width: 480px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 50px;
            background: #fff;
            position: relative;
            overflow-y: auto;
        }

        .right-panel::before {
            content: '';
            position: absolute; top: 0; left: 0;
            width: 100%; height: 4px;
            background: linear-gradient(90deg, #6C63FF, #38BDF8, #A78BFA);
        }

        .login-form-wrap { width: 100%; max-width: 360px; }

        .login-top { margin-bottom: 36px; }
        .login-top .badge-welcome {
            display: inline-flex; align-items: center; gap: 6px;
            background: rgba(108,99,255,0.1);
            color: #6C63FF; border-radius: 20px;
            padding: 5px 14px; font-size: 0.75rem; font-weight: 600;
            margin-bottom: 14px;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .login-top h2 {
            font-size: 1.75rem; font-weight: 900;
            color: #0F0A2E; letter-spacing: -0.5px;
            margin-bottom: 6px;
        }
        .login-top p { color: #6B7280; font-size: 0.875rem; }

        /* Form groups */
        .form-group { margin-bottom: 18px; }
        .form-group label {
            display: block;
            font-size: 0.75rem; font-weight: 700;
            color: #374151; margin-bottom: 7px;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .input-wrap {
            position: relative;
        }
        .input-wrap .bi {
            position: absolute; left: 14px; top: 50%;
            transform: translateY(-50%);
            color: #9CA3AF; font-size: 1rem;
            pointer-events: none; z-index: 2;
            transition: color .2s;
        }
        .input-wrap input {
            width: 100%;
            border: 1.5px solid #E5E7EB;
            border-radius: 12px;
            padding: 12px 14px 12px 42px;
            font-size: 0.9rem; color: #0F0A2E;
            background: #F9FAFB;
            outline: none;
            transition: all .25s;
            font-family: 'Inter', sans-serif;
        }
        .input-wrap input:focus {
            border-color: #6C63FF;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(108,99,255,0.12);
        }
        .input-wrap input:focus + .bi,
        .input-wrap input:focus ~ .bi { color: #6C63FF; }
        .input-wrap .toggle-pw {
            position: absolute; right: 14px; top: 50%;
            transform: translateY(-50%);
            color: #9CA3AF; cursor: pointer; font-size: 1rem;
            z-index: 2; transition: color .2s;
            pointer-events: all;
        }
        .input-wrap .toggle-pw:hover { color: #6C63FF; }

        /* Error */
        .error-box {
            background: rgba(239,68,68,0.08);
            border: 1px solid rgba(239,68,68,0.2);
            border-radius: 10px; padding: 12px 16px;
            color: #DC2626; font-size: 0.85rem; font-weight: 500;
            display: flex; align-items: center; gap: 8px;
            margin-bottom: 18px; animation: shake .4s ease;
        }
        @keyframes shake {
            0%,100% { transform: translateX(0); }
            20%,60%  { transform: translateX(-6px); }
            40%,80%  { transform: translateX(6px); }
        }

        /* Submit button */
        .btn-signin {
            width: 100%;
            padding: 13px;
            border: none; border-radius: 12px;
            background: linear-gradient(135deg, #6C63FF, #A78BFA);
            color: #fff; font-weight: 700; font-size: 0.95rem;
            cursor: pointer; transition: all .28s;
            box-shadow: 0 6px 20px rgba(108,99,255,0.35);
            display: flex; align-items: center; justify-content: center; gap: 8px;
            font-family: 'Inter', sans-serif;
            letter-spacing: 0.2px;
        }
        .btn-signin:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 28px rgba(108,99,255,0.45);
            background: linear-gradient(135deg, #5B52EE, #9478F0);
        }
        .btn-signin:active { transform: translateY(0); }

        /* Demo accounts */
        .demo-accounts {
            margin-top: 28px;
            padding: 16px;
            background: #F9FAFB;
            border-radius: 12px;
            border: 1px solid #F3F4F6;
        }
        .demo-accounts p {
            font-size: 0.72rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.8px; color: #9CA3AF; margin-bottom: 10px;
        }
        .demo-row {
            display: flex; gap: 8px; flex-wrap: wrap;
        }
        .demo-pill {
            flex: 1; min-width: 90px;
            background: #fff; border: 1px solid #E5E7EB;
            border-radius: 8px; padding: 7px 10px;
            cursor: pointer; transition: all .2s;
            text-align: center;
        }
        .demo-pill:hover { border-color: #6C63FF; background: rgba(108,99,255,0.05); }
        .demo-pill .dp-role {
            display: block; font-size: 0.65rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.5px;
            color: #9CA3AF; margin-bottom: 2px;
        }
        .demo-pill .dp-user {
            display: block; font-size: 0.78rem; font-weight: 600; color: #374151;
        }

        .login-footer {
            margin-top: 24px; text-align: center;
            color: #9CA3AF; font-size: 0.75rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .left-panel { display: none; }
            .right-panel { width: 100%; padding: 40px 24px; }
        }
    </style>
</head>
<body>
    <!-- LEFT PANEL -->
    <div class="left-panel">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
        <div class="left-content">
            <div class="hero-icon"><i class="bi bi-tools"></i></div>
            <h1>Sistem <span>Peminjaman</span> Alat</h1>
            <p>Platform modern untuk mengelola peminjaman, pengembalian, dan inventaris alat laboratorium.</p>
            <div class="feature-pills">
                <div class="pill">
                    <div class="pill-icon"><i class="bi bi-upc-scan"></i></div>
                    <span>Scanner barcode & generate label</span>
                </div>
                <div class="pill">
                    <div class="pill-icon"><i class="bi bi-graph-up-arrow"></i></div>
                    <span>Dashboard statistik real-time</span>
                </div>
                <div class="pill">
                    <div class="pill-icon"><i class="bi bi-shield-check"></i></div>
                    <span>Manajemen role & akses user</span>
                </div>
                <div class="pill">
                    <div class="pill-icon"><i class="bi bi-clock-history"></i></div>
                    <span>Log aktivitas & laporan denda</span>
                </div>
            </div>
        </div>
    </div>

    <!-- RIGHT PANEL -->
    <div class="right-panel">
        <div class="login-form-wrap">
            <div class="login-top">
                <div class="badge-welcome"><i class="bi bi-lock-fill"></i> Secure Login</div>
                <h2>Selamat Datang 👋</h2>
                <p>Masuk ke panel administrasi untuk mengelola sistem peminjaman alat.</p>
            </div>

            <?php if ($error): ?>
            <div class="error-box">
                <i class="bi bi-exclamation-circle-fill"></i>
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <form method="POST" id="loginForm" autocomplete="off" novalidate>
                <div class="form-group">
                    <label for="username">Username</label>
                    <div class="input-wrap">
                        <input type="text" id="username" name="username"
                               placeholder="Masukkan username"
                               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                               required autocomplete="username">
                        <i class="bi bi-person"></i>
                    </div>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <input type="password" id="password" name="password"
                               placeholder="Masukkan password" required autocomplete="current-password">
                        <i class="bi bi-lock toggle-pw" onclick="togglePw()" id="eyeIcon"></i>
                    </div>
                </div>
                <button type="submit" class="btn-signin" id="btnSignin">
                    <i class="bi bi-box-arrow-in-right"></i> Masuk ke Dashboard
                </button>
            </form>

            <div class="demo-accounts">
                <p>Akun demo — klik untuk isi otomatis</p>
                <div class="demo-row">
                    <div class="demo-pill" onclick="fillDemo('admin','admin123')">
                        <span class="dp-role">Admin</span>
                        <span class="dp-user">admin</span>
                    </div>
                    <div class="demo-pill" onclick="fillDemo('petugas1','petugas123')">
                        <span class="dp-role">Petugas</span>
                        <span class="dp-user">petugas1</span>
                    </div>
                </div>
            </div>

            <div class="login-footer">
                &copy; 2026 Sistem Peminjaman Alat &mdash; Dibuat dengan ❤️
            </div>
        </div>
    </div>

    <script>
    let pwVisible = false;
    function togglePw() {
        pwVisible = !pwVisible;
        const inp = document.getElementById('password');
        const ico = document.getElementById('eyeIcon');
        inp.type = pwVisible ? 'text' : 'password';
        ico.className = 'bi ' + (pwVisible ? 'bi-eye-slash' : 'bi-lock') + ' toggle-pw';
    }

    function fillDemo(user, pass) {
        document.getElementById('username').value = user;
        document.getElementById('password').value = pass;
        document.getElementById('username').focus();
    }

    document.getElementById('loginForm').addEventListener('submit', function() {
        const btn = document.getElementById('btnSignin');
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Memverifikasi...';
        btn.disabled = true;
    });
    </script>
</body>
</html>
