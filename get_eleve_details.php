<?php
require_once '../includes/db.php';

header('Content-Type: application/json');

$eleve_id = (int)($_GET['eleve_id'] ?? 0);
$annee_id = (int)($_GET['annee_id'] ?? 0);

// Fonction d'échappement si elle n'existe pas
if (!function_exists('escape')) {
    function escape($string) {
        return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
    }
}

// Fonction de formatage de date si elle n'existe pas
if (!function_exists('formatDate')) {
    function formatDate($date) {
        if (!$date || $date == '0000-00-00' || $date == '0000-00-00 00:00:00') return '-';
        try {
            $timestamp = strtotime($date);
            if ($timestamp === false) return '-';
            return date('d/m/Y', $timestamp);
        } catch (Exception $e) {
            return '-';
        }
    }
}

if (!$eleve_id || !$annee_id) {
    echo json_encode(['success' => false, 'message' => 'Paramètres manquants']);
    exit;
}

try {
    // Récupérer les informations de l'élève
    $stmt = $pdo->prepare("
        SELECT * FROM eleves 
        WHERE id = ? AND annee_id = ?
    ");
    $stmt->execute([$eleve_id, $annee_id]);
    $eleve = $stmt->fetch();
    
    if (!$eleve) {
        echo json_encode(['success' => false, 'message' => 'Élève non trouvé']);
        exit;
    }
    
    // Récupérer tous les conseils auxquels cet élève a participé
    $stmt = $pdo->prepare("
        SELECT c.*, 
               GROUP_CONCAT(DISTINCT CONCAT(prof.nom, ' ', prof.prenom) ORDER BY prof.nom, prof.prenom SEPARATOR ', ') as professeurs_noms
        FROM conseils c
        INNER JOIN eleve_conseil ec ON c.id = ec.conseil_id
        LEFT JOIN prof_conseil pc ON c.id = pc.conseil_id
        LEFT JOIN professeurs prof ON pc.professeur_id = prof.id AND prof.annee_id = ?
        WHERE ec.eleve_id = ? AND c.annee_id = ?
        GROUP BY c.id
        ORDER BY c.date_conseil DESC
    ");
    $stmt->execute([$annee_id, $eleve_id, $annee_id]);
    $conseils = $stmt->fetchAll();
    
    // Formater les données pour l'affichage
    $eleve['date_convocation'] = formatDate($eleve['date_convocation']);
    
    foreach ($conseils as &$conseil) {
        $conseil['date_conseil'] = formatDate($conseil['date_conseil']);
        $conseil['motif'] = escape($conseil['motif']);
        $conseil['motif_general'] = escape($conseil['motif_general']);
        $conseil['autres_participants'] = escape($conseil['autres_participants']);
        $conseil['professeurs_noms'] = escape($conseil['professeurs_noms']);
    }
    
    echo json_encode([
        'success' => true, 
        'eleve' => [
            'id' => $eleve['id'],
            'nom' => escape($eleve['nom']),
            'prenom' => escape($eleve['prenom']),
            'classe' => escape($eleve['classe']),
            'parent_nom' => escape($eleve['parent_nom']),
            'parent_contact' => escape($eleve['parent_contact']),
            'date_convocation' => $eleve['date_convocation']
        ],
        'conseils' => $conseils
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur de base de données : ' . $e->getMessage()]);
}