<?php
require_once 'classes/Database.php';

try {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    // SQL query to select 5 students from each department/niveau/specialite
    $sql = "
    WITH RankedStudents AS (
        SELECT 
            e.matricule,
            e.nom,
            e.prenom,
            a.email,
            d.nom as nom_departement,
            f.nom as nom_formation,
            n.nom as nom_niveau,
            sp.nom as nom_specialite,
            ROW_NUMBER() OVER (
                PARTITION BY d.nom, n.nom, sp.nom 
                ORDER BY e.matricule
            ) as rn
        FROM etudiants e
        INNER JOIN accounts a ON e.account_id = a.id
        INNER JOIN groupes g ON e.groupe_id = g.id
        INNER JOIN sections s ON g.section_id = s.id
        INNER JOIN specialites sp ON s.specialite_id = sp.id
        INNER JOIN niveaux n ON sp.niveau_id = n.id
        INNER JOIN formations f ON n.formation_id = f.id
        INNER JOIN departements d ON f.departement_id = d.id
        WHERE a.email IS NOT NULL AND a.email != ''
    )
    SELECT 
        matricule,
        nom,
        prenom,
        email,
        nom_departement,
        nom_formation,
        nom_niveau,
        nom_specialite
    FROM RankedStudents
    WHERE rn <= 1
    ORDER BY nom_departement, nom_niveau, nom_specialite, rn
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Group by department for better structure
    $grouped = [];
    foreach ($students as $student) {
        $dept = $student['nom_departement'];
        $formation = $student['nom_formation'];
        $niveau = $student['nom_niveau'];
        $specialite = $student['nom_specialite'];
        
        if (!isset($grouped[$dept])) {
            $grouped[$dept] = [];
        }
        if (!isset($grouped[$dept][$formation])) {
            $grouped[$dept][$formation] = [];
        }
        if (!isset($grouped[$dept][$formation][$niveau])) {
            $grouped[$dept][$formation][$niveau] = [];
        }
        if (!isset($grouped[$dept][$formation][$niveau][$specialite])) {
            $grouped[$dept][$formation][$niveau][$specialite] = [];
        }
        
        $grouped[$dept][$formation][$niveau][$specialite][] = [
            'matricule' => $student['matricule'],
            'nom' => $student['nom'],
            'prenom' => $student['prenom'],
            'email' => $student['email']
        ];
    }
    
    $data = [
        'success' => true,
        'total_students' => count($students),
        'students' => $students,
        'grouped_by_structure' => $grouped,
        'generated_at' => date('Y-m-d H:i:s')
    ];
    
    // Save to JSON file
    $filename = 'students_export_' . date('Y-m-d_H-i-s') . '.json';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    file_put_contents($filename, $json);
    
    echo "✓ Export successful!\n";
    echo "File saved: $filename\n";
    echo "Total students exported: " . count($students) . "\n";
    
} catch (Exception $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
}
?>
