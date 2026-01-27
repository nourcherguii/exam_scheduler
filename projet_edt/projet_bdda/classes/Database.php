<?php
class Database {
    private static $instance = null;
    private $conn;

    private $host = 'sql201.infinityfree.com';   // hostname InfinityFree
    private $user = 'if0_41006682';              // username MySQL
    private $pass = 'nadanourroum';              // mot de passe MySQL
    private $db_name = 'if0_41006682_projet_bdd_db'; // nom exact de la base

    private function __construct() {
        try {
            $this->conn = new PDO(
                "mysql:host={$this->host};dbname={$this->db_name};charset=utf8mb4",
                $this->user,
                $this->pass
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            die("Connection failed: " . $e->getMessage());
        }
    }

    public static function getInstance() {
        if (!self::$instance) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->conn;
    }
}