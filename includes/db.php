<?php
/**
 * Connexion à la base de données MySQL avec PDO
 */

$host = 'localhost';
$dbname = 'conseils_discipline';
$username = 'root'; // À modifier selon votre configuration
$password = '';     // À modifier selon votre configuration

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    die("Erreur de connexion à la base de données : " . $e->getMessage());
}

/**
 * Fonction pour créer le dossier uploads s'il n'existe pas
 */
function createUploadsDir() {
    $uploadDir = __DIR__ . '/../assets/uploads/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    return $uploadDir;
}

/**
 * Fonction pour upload de fichiers
 */
function uploadFile($file, $allowedTypes = ['pdf', 'jpg', 'jpeg', 'png']) {
    if (!isset($file['tmp_name']) || !$file['tmp_name']) {
        return false;
    }
    
    $uploadDir = createUploadsDir();
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($fileExtension, $allowedTypes)) {
        throw new Exception("Type de fichier non autorisé. Types acceptés : " . implode(', ', $allowedTypes));
    }
    
    $fileName = uniqid() . '_' . time() . '.' . $fileExtension;
    $uploadPath = $uploadDir . $fileName;
    
    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return $fileName;
    }
    
    throw new Exception("Erreur lors de l'upload du fichier");
}

/**
 * Fonction pour formater les dates
 */
function formatDate($date, $format = 'd/m/Y') {
    if (!$date) return '';
    return date($format, strtotime($date));
}

/**
 * Fonction pour échapper les chaînes HTML
 */
function escape($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}
?>