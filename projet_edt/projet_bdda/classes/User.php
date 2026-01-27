<?php
require_once __DIR__ . '/Database.php';

abstract class User {
    protected $id;
    protected $email;
    protected $role;
    protected $db;

    public function __construct($id, $email, $role) {
        $this->id = $id;
        $this->email = $email;
        $this->role = $role;
        $this->db = Database::getInstance()->getConnection();
    }

    public static function login($identifier, $password) {
        $db = Database::getInstance()->getConnection();
        
        // Tentative par Email
        $stmt = $db->prepare("SELECT * FROM accounts WHERE email = ? AND is_active = 1");
        $stmt->execute([$identifier]);
        $account = $stmt->fetch();

        // Si non trouvé et que l'identifiant ressemble à un matricule, tenter par matricule
        if (!$account) {
            $stmt = $db->prepare("
                SELECT a.* FROM accounts a 
                JOIN etudiants e ON a.id = e.account_id 
                WHERE e.matricule = ? AND a.is_active = 1
            ");
            $stmt->execute([$identifier]);
            $account = $stmt->fetch();
        }

        if ($account && password_verify($password, $account['password'])) {
            return $account;
        }
        return false;
    }

    abstract public function getDashboardURL();
}

class StudentUser extends User {
    public function getDashboardURL() {
        return "dashboards/etudiant.php";
    }

    public function getProfileData() {
        $stmt = $this->db->prepare("
            SELECT 
                e.*, 
                g.nom as groupe_nom, 
                sect.nom as section_nom, 
                spec.nom as specialite_nom, 
                niv.nom as niveau_nom, 
                form.nom as formation_nom, 
                dept.nom as departement_nom,
                f.nom as faculte_nom
            FROM etudiants e
            JOIN groupes g ON e.groupe_id = g.id
            JOIN sections sect ON g.section_id = sect.id
            JOIN specialites spec ON sect.specialite_id = spec.id
            JOIN niveaux niv ON spec.niveau_id = niv.id
            JOIN formations form ON niv.formation_id = form.id
            JOIN departements dept ON form.departement_id = dept.id
            JOIN facultes f ON dept.faculte_id = f.id
            WHERE e.account_id = ?
        ");
        $stmt->execute([$this->id]);
        return $stmt->fetch();
    }
}

class ProfessorUser extends User {
    public function getDashboardURL() {
        return "dashboards/professeur.php";
    }
}

class AdminUser extends User {
    // Englobe Doyen, Chef de dept, Respo examens
    public function getDashboardURL() {
        switch ($this->role) {
            case 'doyen': return "dashboards/admin/doyen.php";
            case 'vice_doyen': return "dashboards/admin/vice_doyen.php";
            case 'chef_departement': return "dashboards/admin/chef_departement.php";
            case 'respo_examens': return "dashboards/admin/respo_examens.php";
            default: return "dashboards/admin/main.php";
        }
    }

    public function getStaffProfileData() {
        // Cette requête cherche dans les tables spécifiques selon le rôle
        $table = '';
        switch ($this->role) {
            case 'doyen':
            case 'vice_doyen':
                $table = 'administration_faculte';
                break;
            case 'chef_departement':
                $table = 'chefs_departement';
                break;
            case 'respo_examens':
                $table = 'responsables_examens';
                break;
        }

        if (!$table) return null;

        $stmt = $this->db->prepare("
            SELECT t.*, f.nom as faculte_nom
            FROM $table t
            LEFT JOIN facultes f ON (CASE WHEN '$table' = 'administration_faculte' THEN t.faculte_id ELSE NULL END) = f.id
            WHERE t.account_id = ?
        ");
        
        // Note: For departments, we might need JOIN with dept table too, 
        // but for Doyen/Vice-Doyen this is enough for now.
        if ($table !== 'administration_faculte' && $table !== 'responsables_examens') {
            $stmt = $this->db->prepare("
                SELECT t.*, d.nom as departement_nom, f.nom as faculte_nom
                FROM $table t
                JOIN departements d ON t.departement_id = d.id
                JOIN facultes f ON d.faculte_id = f.id
                WHERE t.account_id = ?
            ");
        } else {
            // Pour administration_faculte et responsables_examens (liés directement à la faculté)
            $stmt = $this->db->prepare("
                SELECT t.*, f.nom as faculte_nom
                FROM $table t
                JOIN facultes f ON t.faculte_id = f.id
                WHERE t.account_id = ?
            ");
        }

        $stmt->execute([$this->id]);
        return $stmt->fetch();
    }
}
