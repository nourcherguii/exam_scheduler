<?php
session_start();
require_once 'classes/User.php';

$error = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['username'] ?? ''; // On utilise email comme identifiant
    $password = $_POST['password'] ?? '';

    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare("SELECT * FROM accounts WHERE email = ? AND is_active = 1");
    $stmt->execute([$email]);
    $account = $stmt->fetch();
    
    $admin_roles = ['doyen', 'vice_doyen', 'respo_examens', 'chef_departement'];
    
    if (!$account) {
        $error = "Identifiant (Email) inconnu ou compte inactif.";
    } elseif (!password_verify($password, $account['password'])) {
        $error = "Mot de passe incorrect.";
    } elseif (!in_array($account['role'], $admin_roles)) {
        $error = "Accès refusé. Cette zone est réservée à l'administration.";
    } else {
        $_SESSION['user_id'] = $account['id'];
        $_SESSION['email'] = $account['email'];
        $_SESSION['role'] = $account['role'];
        
        $user = new AdminUser($account['id'], $account['email'], $account['role']);
        header("Location: " . $user->getDashboardURL());
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion Administrateur - UMBB</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .poppins {
            font-family: 'Poppins', sans-serif;
        }
        .login-card {
            background: white;
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            max-width: 450px;
            width: 100%;
        }
        .login-header {
            background: linear-gradient(135deg, #0F3B66 0%, #1B5E96 100%);
            padding: 40px 30px;
            text-align: center;
            color: white;
        }
        .form-group {
            margin-bottom: 24px;
        }
        .form-label {
            display: block;
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
            font-size: 14px;
        }
        .form-input {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s ease;
            background: #f9fafb;
        }
        .form-input:focus {
            outline: none;
            border-color: #0F3B66;
            background: white;
            box-shadow: 0 0 0 4px rgba(15, 59, 102, 0.1);
        }
        .input-wrapper {
            position: relative;
        }
        .input-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
        }
        .input-wrapper .form-input {
            padding-left: 48px;
        }
        .btn-login {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #0F3B66 0%, #1B5E96 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(15, 59, 102, 0.3);
        }
        .btn-login:hover {
            background: linear-gradient(135deg, #0a2d4d 0%, #164d7a 100%);
            box-shadow: 0 6px 20px rgba(15, 59, 102, 0.4);
            transform: translateY(-2px);
        }
        .error-box {
            background: #fee2e2;
            border: 2px solid #ef4444;
            color: #dc2626;
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .checkbox-wrapper {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .checkbox-wrapper input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #0F3B66;
            cursor: pointer;
        }
        .link {
            color: #0F3B66;
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s ease;
        }
        .link:hover {
            color: #0a2d4d;
            text-decoration: underline;
        }
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .login-card {
            animation: slideUp 0.5s ease-out;
        }
        .admin-icon-bg {
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-header">
            <div class="w-20 h-20 admin-icon-bg rounded-2xl flex items-center justify-center mx-auto mb-4">
                <i data-lucide="shield-check" class="w-10 h-10 text-white"></i>
            </div>
            <h1 class="text-3xl font-bold poppins mb-2">Connexion Administrateur</h1>
            <p class="text-blue-100">Accédez à votre espace d'administration</p>
        </div>
        
        <div class="p-8">
            <?php if ($error): ?>
                <div class="error-box">
                    <i data-lucide="alert-circle" class="w-5 h-5 flex-shrink-0"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label class="form-label">Email Administrateur</label>
                    <div class="input-wrapper">
                        <i data-lucide="user" class="input-icon w-5 h-5"></i>
                        <input 
                            type="text" 
                            name="username" 
                            class="form-input" 
                            placeholder="Votre email administrateur"
                            required
                        >
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Mot de passe</label>
                    <div class="input-wrapper">
                        <i data-lucide="lock" class="input-icon w-5 h-5"></i>
                        <input 
                            type="password" 
                            id="password"
                            name="password" 
                            class="form-input" 
                            placeholder="Votre mot de passe"
                            required
                        >
                        <button 
                            type="button" 
                            onclick="togglePassword()" 
                            class="absolute right-4 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600"
                        >
                            <i id="eye-icon" data-lucide="eye" class="w-5 h-5"></i>
                        </button>
                    </div>
                </div>
                
                <div class="flex items-center justify-between mb-6">
                    <div class="checkbox-wrapper">
                        <input type="checkbox" id="remember" name="remember-me">
                        <label for="remember" class="text-sm text-gray-600 cursor-pointer">Se souvenir</label>
                    </div>
                    <a href="#" class="link text-sm">Mot de passe oublié?</a>
                </div>
                
                <button type="submit" class="btn-login">
                    <i data-lucide="log-in" class="w-5 h-5 inline mr-2"></i>
                    Se connecter
                </button>
            </form>
            
            <div class="mt-6 text-center">
                <a href="index.php" class="link text-sm inline-flex items-center gap-2">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                    Retour à l'accueil
                </a>
            </div>
        </div>
    </div>

    <script>
        lucide.createIcons();
        
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eye-icon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeIcon.setAttribute('data-lucide', 'eye-off');
            } else {
                passwordInput.type = 'password';
                eyeIcon.setAttribute('data-lucide', 'eye');
            }
            lucide.createIcons();
        }
    </script>
</body>
</html>