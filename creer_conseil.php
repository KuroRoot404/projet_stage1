<?php
require_once 'includes/db.php';

$annee_id = (int)($_GET['annee_id'] ?? 0);
$message = '';
$messageType = '';

// Fonction d'échappement
if (!function_exists('escape')) {
    function escape($string) {
        return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
    }
}

// Fonction d'upload de fichier
if (!function_exists('uploadFile')) {
    function uploadFile($file, $allowedTypes = ['pdf', 'jpg', 'jpeg', 'png']) {
        $uploadDir = 'uploads/';
        
        // Créer le dossier s'il n'existe pas
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileName = $file['name'];
        $fileTemp = $file['tmp_name'];
        $fileSize = $file['size'];
        $fileError = $file['error'];
        
        // Vérifier les erreurs
        if ($fileError !== UPLOAD_ERR_OK) {
            throw new Exception('Erreur lors de l\'upload du fichier');
        }
        
        // Vérifier la taille (max 10MB)
        if ($fileSize > 10 * 1024 * 1024) {
            throw new Exception('Le fichier est trop volumineux (max 10MB)');
        }
        
        // Vérifier l'extension
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (!in_array($fileExt, $allowedTypes)) {
            throw new Exception('Type de fichier non autorisé');
        }
        
        // Générer un nom unique
        $newFileName = uniqid('', true) . '.' . $fileExt;
        $destination = $uploadDir . $newFileName;
        
        // Déplacer le fichier
        if (!move_uploaded_file($fileTemp, $destination)) {
            throw new Exception('Erreur lors de la sauvegarde du fichier');
        }
        
        return $newFileName;
    }
}

// Vérification de l'existence de l'année scolaire
try {
    $stmt = $pdo->prepare("SELECT * FROM annees_scolaires WHERE id = ?");
    $stmt->execute([$annee_id]);
    $annee = $stmt->fetch();
    
    if (!$annee) {
        header('Location: index.php');
        exit;
    }
} catch (PDOException $e) {
    header('Location: index.php');
    exit;
}

// Traitement de l'ajout d'élève
if ((isset($_POST['action']) && $_POST['action'] === 'add_student')) {
    // Vérifier si c'est une requête AJAX
    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
              strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    
    // Log des données reçues pour debug
    if ($isAjax) {
        error_log("=== DONNÉES REÇUES POUR AJOUT ÉLÈVE ===");
        error_log("POST data: " . print_r($_POST, true));
    }
    
    // Récupération et nettoyage des données
    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $classe = trim($_POST['classe'] ?? '');
    $niveau = trim($_POST['niveau'] ?? '');
    $filiere = trim($_POST['filiere'] ?? '');
    $departement = trim($_POST['departement'] ?? '');
    $responsable = trim($_POST['responsable'] ?? '');
    $parent_nom = trim($_POST['parent_nom'] ?? '');
    $parent_contact = trim($_POST['parent_contact'] ?? '');
    $date_convocation = $_POST['date_convocation'] ?? '';
    
    // Validation des champs obligatoires
    $erreurs = [];
    $champsObligatoires = [
        'nom' => $nom,
        'prenom' => $prenom, 
        'classe' => $classe,
        'niveau' => $niveau,
        'responsable' => $responsable,
        'parent_nom' => $parent_nom,
        'parent_contact' => $parent_contact
    ];
    
    foreach ($champsObligatoires as $champ => $valeur) {
        if (empty($valeur) || strlen($valeur) < 2) {
            $erreurs[] = $champ;
        }
    }
    
    if (!empty($erreurs)) {
        $messageErreur = 'Champs obligatoires manquants ou trop courts : ' . implode(', ', $erreurs);
        
        if ($isAjax) {
            error_log("=== ERREURS DE VALIDATION ===");
            error_log($messageErreur);
            error_log("Détails des champs:");
            foreach ($champsObligatoires as $champ => $valeur) {
                error_log("  $champ: '$valeur' (longueur: " . strlen($valeur) . ", " . (empty($valeur) ? 'VIDE' : 'OK') . ")");
            }
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false, 
                'message' => $messageErreur,
                'debug' => [
                    'champs_recus' => $champsObligatoires,
                    'champs_manquants' => $erreurs
                ]
            ]);
            exit;
        }
        
        $message = $messageErreur;
        $messageType = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO eleves (nom, prenom, classe, niveau, filiere, departement, responsable, parent_nom, parent_contact, date_convocation, annee_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $result = $stmt->execute([
                $nom, $prenom, $classe, $niveau, $filiere, $departement, 
                $responsable, $parent_nom, $parent_contact, 
                $date_convocation ?: null, $annee_id
            ]);
            
            if ($isAjax) {
                error_log("=== SUCCÈS AJOUT ÉLÈVE ===");
                error_log("Élève ajouté: $prenom $nom");
                
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'message' => "Élève $prenom $nom ajouté avec succès !"
                ]);
                exit;
            }
            
            $message = "Élève $prenom $nom ajouté avec succès !";
            $messageType = 'success';
        } catch (PDOException $e) {
            $errorMessage = 'Erreur lors de l\'ajout de l\'élève : ' . $e->getMessage();
            
            if ($isAjax) {
                error_log("=== ERREUR BASE DE DONNÉES ===");
                error_log($errorMessage);
                
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false, 
                    'message' => $errorMessage
                ]);
                exit;
            }
            
            $message = $errorMessage;
            $messageType = 'danger';
        }
    }
}

elseif ((isset($_POST['action']) && $_POST['action'] === 'add_teacher')) {
    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $matiere = trim($_POST['matiere'] ?? '');
    
    if (empty($nom) || empty($prenom) || empty($matiere)) {
        $message = 'Tous les champs sont obligatoires pour ajouter un membre.';
        $messageType = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO professeurs (nom, prenom, matiere, annee_id) 
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$nom, $prenom, $matiere, $annee_id]);
            
            header("Location: " . $_SERVER['REQUEST_URI'] . "&member_added=1");
            exit;
        } catch (PDOException $e) {
            $message = 'Erreur lors de l\'ajout du membre : ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}
// Traitement de la création du conseil
elseif ($_POST['action'] ?? '' === 'create_conseil') {
    $date_conseil = $_POST['date_conseil'] ?? '';
    $motif_general = trim($_POST['motif_general'] ?? '');
    $recommandations = trim($_POST['recommandations'] ?? '');
    $eleves_selected = $_POST['eleves_selected'] ?? [];
    $professeurs_selected = $_POST['professeurs_selected'] ?? [];
    $presence_eleves = $_POST['presence_eleves'] ?? [];
    $presence_professeurs = $_POST['presence_professeurs'] ?? [];
    
    if (empty($date_conseil)) {
        $message = 'La date du conseil est obligatoire.';
        $messageType = 'danger';
    } elseif (empty($motif_general)) {
        $message = 'Le motif général du conseil est obligatoire.';
        $messageType = 'danger';
    } elseif (empty($eleves_selected)) {
        $message = 'Vous devez sélectionner au moins un élève.';
        $messageType = 'danger';
    } else {
        try {
            // Début de transaction
            $pdo->beginTransaction();
            
            // Upload des fichiers
            $convocation = '';
            $pv = '';
            $decision = '';
            
            if (isset($_FILES['convocation']) && $_FILES['convocation']['tmp_name']) {
                $convocation = uploadFile($_FILES['convocation'], ['pdf']);
            }
            if (isset($_FILES['pv']) && $_FILES['pv']['tmp_name']) {
                $pv = uploadFile($_FILES['pv'], ['pdf']);
            }
            if (isset($_FILES['decision']) && $_FILES['decision']['tmp_name']) {
                $decision = uploadFile($_FILES['decision'], ['pdf']);
            }
            
            // Insertion du conseil
            $stmt = $pdo->prepare("
                INSERT INTO conseils (date_conseil, annee_id, motif_general, convocation, pv, decision, recommandations) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$date_conseil, $annee_id, $motif_general, $convocation, $pv, $decision, $recommandations]);
            $conseil_id = $pdo->lastInsertId();
            
            // Association des élèves avec présence
            foreach ($eleves_selected as $eleve_id) {
                $motif = trim($_POST["motif_$eleve_id"] ?? '');
                $present = isset($presence_eleves[$eleve_id]) ? 1 : 0;
                $piece_justificative = '';
                
                // Upload de la pièce justificative pour cet élève
                if (isset($_FILES["piece_$eleve_id"]) && $_FILES["piece_$eleve_id"]['tmp_name']) {
                    $piece_justificative = uploadFile($_FILES["piece_$eleve_id"], ['pdf', 'jpg', 'jpeg', 'png']);
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO eleve_conseil (eleve_id, conseil_id, motif, piece_justificative, present) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$eleve_id, $conseil_id, $motif, $piece_justificative, $present]);
            }
            
            // Association des professeurs avec présence
            if (!empty($professeurs_selected)) {
                foreach ($professeurs_selected as $prof_id) {
                    $present = isset($presence_professeurs[$prof_id]) ? 1 : 0;
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO prof_conseil (professeur_id, conseil_id, present) 
                        VALUES (?, ?, ?)
                    ");
                    $stmt->execute([$prof_id, $conseil_id, $present]);
                }
            }
            
            // Association des autres participants
            $participants_nom = $_POST['participant_nom'] ?? [];
            $participants_prenom = $_POST['participant_prenom'] ?? [];
            $participants_fonction = $_POST['participant_fonction'] ?? [];
            $participants_type = $_POST['participant_type'] ?? [];
            
            for ($i = 0; $i < count($participants_nom); $i++) {
                if (!empty(trim($participants_nom[$i]))) {
                    $stmt = $pdo->prepare("
                        INSERT INTO autres_participants (conseil_id, nom, prenom, fonction, type) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $conseil_id,
                        trim($participants_nom[$i]),
                        trim($participants_prenom[$i]),
                        trim($participants_fonction[$i]),
                        $participants_type[$i]
                    ]);
                }
            }
            
            // Validation de la transaction
            $pdo->commit();
            
            $message = 'Conseil de discipline créé avec succès !';
            $messageType = 'success';
            
            // Redirection après succès
            header("Location: dashboard.php?annee_id=$annee_id&success=1");
            exit;
            
        } catch (Exception $e) {
            // Annulation de la transaction en cas d'erreur
            $pdo->rollBack();
            $message = 'Erreur lors de la création : ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Gestion des messages de succès
if (isset($_GET['member_added']) && $_GET['member_added'] == '1') {
    $message = 'Membre du conseil ajouté avec succès !';
    $messageType = 'success';
}

if (isset($_GET['success']) && $_GET['success'] == '1') {
    $message = 'Conseil de discipline créé avec succès !';
    $messageType = 'success';
}

// Récupération des élèves
try {
    $stmt = $pdo->prepare("
        SELECT * FROM eleves 
        WHERE annee_id = ? 
        ORDER BY nom, prenom
    ");
    $stmt->execute([$annee_id]);
    $eleves = $stmt->fetchAll();
} catch (PDOException $e) {
    $eleves = [];
}

// Récupération des professeurs
try {
    $stmt = $pdo->prepare("
        SELECT * FROM professeurs 
        WHERE annee_id = ? 
        ORDER BY nom, prenom
    ");
    $stmt->execute([$annee_id]);
    $professeurs = $stmt->fetchAll();
} catch (PDOException $e) {
    $professeurs = [];
}

// Options pour les dropdowns
$niveaux = ['Licence', 'Master'];
$filieres = [
    'Licence' => [
        'Droit et Ethique',
        'Droit Privé',
        'Droit public',
        'Management des organisations et des projets',
        'Marketing et Communication',
        'Economie',
        'Systeme informatique ,Reseaux et Télécomunications',
        'Systeme informatique et Logiciel',
        'Agro-Bachelor'
    ],
    'Master' => [
        'Droit des Affaires',
        'Droits de l\'homme et Action Humanitaire',
        'Droit public',
        'Droit privé',
        'Relations Internationales et diplomatie',
        'Securité Internationale et Strategie',
        'Gestion des conflits et paix',
        'comptabilité ,Controle et Audit',
        'Etique Economie et Developement Durable',
        'Gouvernance et Responsable Societale des Entreprises',
        'Management des Organisations et des Projets',
        'Banque,Finance et Assurnce',
        'Economie et Statistique',
        'Gestion des territoires et Developpement local'
    ]
];
$departements = [
    "Sciences Juridiques,Politique et de l'Administration (SJPA)", 
    'Science Economie et de Gestion (SEG)',  
    'Genie Informatique (GI)', 
    'Science Agronomique (SA)'
];
$responsables = [
    "Justin ILBOUDO,SJ,PhD", 
    "Abel N'DJONON,SJ,PhD", 
    'Martin Claude DOMFANG,SJ,PhD', 
    'prof Kati COULIBALY'
];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouveau Conseil - <?php echo escape($annee['libelle']); ?> | Conseils de Discipline</title>
    <link rel="icon" type="image/png" href="assets/images/CJ.png">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --cerap-blue: #1a3b5c;
            --cerap-gold: #c8aa6e;
            --cerap-light-blue: #2c5aa0;
            --cerap-success: #28a745;
            --cerap-danger: #dc3545;
            --cerap-warning: #ffc107;
            --cerap-light-gray: #f8f9fa;
            --shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            --border-radius: 12px;
        }

        body {
            margin: 0;
            padding: 20px;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem 2rem;
            background: linear-gradient(135deg, var(--cerap-blue), var(--cerap-light-blue));
            color: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            margin-bottom: 2rem;
        }

        .header-content h1 {
            margin: 0;
            font-size: 1.8rem;
            font-weight: 600;
        }

        .header-content p {
            margin: 0.5rem 0 0 0;
            font-size: 1rem;
            color: var(--cerap-gold);
            opacity: 0.9;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            margin-left: 1.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .nav-links a:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateY(-2px);
        }

        .quick-add-buttons {
            text-align: center;
            margin: 2rem 0;
        }

        .btn-quick-add {
            margin: 0 1rem;
            padding: 1rem 2rem;
            background: linear-gradient(135deg, var(--cerap-success), #34ce57);
            color: white;
            border: none;
            border-radius: 25px;
            cursor: pointer;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            box-shadow: var(--shadow);
        }

        .btn-quick-add:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(40, 167, 69, 0.4);
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            background: white;
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: transform 0.3s ease;
        }

        .card:hover {
            transform: translateY(-2px);
        }

        .card-header {
            background: linear-gradient(135deg, var(--cerap-light-blue), var(--cerap-blue));
            color: white;
            padding: 1.5rem;
            font-weight: 600;
            font-size: 1.2rem;
        }

        .card-body {
            padding: 2rem;
        }

        .card-body.scrollable {
            max-height: 500px;
            overflow-y: auto;
            padding-right: 15px;
            /* Personnalisation de la scrollbar */
            scrollbar-width: thin;
            scrollbar-color: var(--cerap-light-blue) #f0f0f0;
        }

        /* Style pour la scrollbar sur Chrome/Safari */
        .card-body.scrollable::-webkit-scrollbar {
            width: 8px;
        }

        .card-body.scrollable::-webkit-scrollbar-track {
            background: #f0f0f0;
            border-radius: 4px;
        }

        .card-body.scrollable::-webkit-scrollbar-thumb {
            background: var(--cerap-light-blue);
            border-radius: 4px;
        }

        .card-body.scrollable::-webkit-scrollbar-thumb:hover {
            background: var(--cerap-blue);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: var(--cerap-blue);
            font-weight: 600;
        }

        .form-control, .form-select {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--cerap-light-blue);
            box-shadow: 0 0 0 3px rgba(44, 90, 160, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }

        .student-card, .teacher-card {
            position: relative;
            padding: 15px;
            margin-bottom: 10px;
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 8px;
        }

        .delete-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 4px;
            padding: 5px 10px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .delete-btn:hover {
            background: #c82333;
            transform: scale(1.05);
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: var(--border-radius);
            margin: 2rem 0;
            box-shadow: var(--shadow);
        }

        .empty-state-icon {
            font-size: 4rem;
            margin-bottom: 1.5rem;
            color: var(--cerap-light-blue);
            opacity: 0.7;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 700px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            animation: slideIn 0.3s ease;
            max-height: 90vh; /* hauteur maximum de 90% de la fenêtre */
            overflow-y: auto; /* ajoute la scrollbar verticale */
            position: relative;
            margin: 2% auto; /* réduit la marge en haut */
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-50px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .modal-header {
            background: linear-gradient(135deg, var(--cerap-light-blue), var(--cerap-blue));
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 1.3rem;
            font-weight: 600;
        }

        .close {
            color: white;
            font-size: 2rem;
            font-weight: bold;
            cursor: pointer;
            transition: transform 0.3s ease;
        }

        .close:hover {
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 2rem;
            max-height: calc(80vh - 120px); /* hauteur maximum moins l'espace pour le header */
            overflow-y: auto;
        }

        .modal-footer {
            position: sticky;
            bottom: 0;
            background: white;
            padding: 1rem;
            border-top: 1px solid #dee2e6;
            text-align: center;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--cerap-light-blue), var(--cerap-blue));
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, var(--cerap-success), #34ce57);
            color: white;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--cerap-danger), #e85a5a);
            color: white;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .btn-lg {
            padding: 1rem 2rem;
            font-size: 1.1rem;
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: var(--border-radius);
            margin-bottom: 1.5rem;
            font-weight: 500;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid var(--cerap-success);
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid var(--cerap-danger);
        }

        .alert-info {
            background: #cce7ff;
            color: #004085;
            border-left: 4px solid var(--cerap-light-blue);
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .required {
            color: var(--cerap-danger);
        }

        .refresh-notice {
            background: #e7f3ff;
            padding: 1rem;
            border-radius: 8px;
            margin-top: 1rem;
            color: var(--cerap-blue);
            font-size: 0.9rem;
        }

        .student-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 0.5rem;
            margin: 0.5rem 0;
            font-size: 0.9rem;
            color: #666;
        }

        .info-item {
            background: #f8f9fa;
            padding: 0.3rem 0.5rem;
            border-radius: 4px;
        }

        .presence-section {
            background: #f8f9ff;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            margin: 2rem 0;
            border-left: 4px solid var(--cerap-light-blue);
        }

        .presence-section h3 {
            color: var(--cerap-blue);
            margin-top: 0;
        }

        .stats-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 2rem 0;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            text-align: center;
            box-shadow: var(--shadow);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--cerap-light-blue);
        }

        .stat-label {
            color: #666;
            margin-top: 0.5rem;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .btn-quick-add {
                display: block;
                margin: 0.5rem 0;
            }
            
            .header-content {
                flex-direction: column;
                text-align: center;
            }
            
            .nav-links {
                margin-top: 1rem;
            }
        }

        .scrollable-section {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
        }

        .student-card, .teacher-card {
            position: relative;
            padding: 15px;
            margin-bottom: 10px;
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 8px;
        }

        .delete-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 4px;
            padding: 5px 10px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .delete-btn:hover {
            background: #c82333;
            transform: scale(1.05);
        }

        @keyframes fadeOut {
            from { 
                opacity: 1;
                transform: translateX(0);
            }
            to { 
                opacity: 0;
                transform: translateX(-20px);
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="header-content fade-in">
            <div class="logo">
                <h1><i class="fas fa-balance-scale"></i> Conseils de Discipline</h1>
                <p>Nouveau Conseil - Année <?php echo escape($annee['libelle']); ?></p>
            </div>
            <nav class="nav-links">
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                <a href="dashboard.php?annee_id=<?php echo $annee_id; ?>"><i class="fas fa-chart-line"></i> Dashboard</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> fade-in">
                <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>"></i>
                <?php echo escape($message); ?>
            </div>
        <?php endif; ?>

        <!-- Statistiques rapides -->
        <div class="stats-summary fade-in">
            <div class="stat-card">
                <div class="stat-number"><?php echo count($eleves); ?></div>
                <div class="stat-label"><i class="fas fa-users"></i> Élèves enregistrés</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count($professeurs); ?></div>
                <div class="stat-label"><i class="fas fa-chalkboard-teacher"></i> Membres du conseil</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" id="selected-count">0</div>
                <div class="stat-label"><i class="fas fa-check-square"></i> Élèves sélectionnés</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" id="present-count">0</div>
                <div class="stat-label"><i class="fas fa-user-check"></i> Présents prévus</div>
            </div>
        </div>

        <!-- Boutons d'ajout rapide -->
        <div class="quick-add-buttons fade-in">
            <button type="button" class="btn-quick-add" onclick="ouvrirModalEleve()">
                <i class="fas fa-user-plus"></i> Ajouter un élève
            </button>
            <button type="button" class="btn-quick-add" onclick="ouvrirModalMembre()">
                <i class="fas fa-user-tie"></i> Ajouter un membre du conseil
            </button>
        </div>

        <?php if (empty($eleves)): ?>
            <div class="empty-state fade-in">
                <div class="empty-state-icon"><i class="fas fa-users"></i></div>
                <h3>Aucun élève enregistré</h3>
                <p>Vous devez d'abord ajouter des élèves avant de créer un conseil de discipline.</p>
                <button type="button" class="btn btn-primary btn-lg" onclick="ouvrirModalEleve()">
                    <i class="fas fa-user-plus"></i> Ajouter votre premier élève
                </button>
            </div>
        <?php else: ?>

        <!-- Formulaire principal -->
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-calendar-alt"></i> Informations générales du conseil</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create_conseil">

                    <div class="form-row">
                        <div class="form-group">
                            <label for="date_conseil"><i class="fas fa-calendar"></i> Date du conseil <span class="required">*</span></label>
                            <input type="date" id="date_conseil" name="date_conseil" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="motif_general"><i class="fas fa-clipboard-list"></i> Motif général <span class="required">*</span></label>
                            <textarea id="motif_general" name="motif_general" class="form-control" rows="3" required placeholder="Décrivez le motif principal du conseil de discipline..."></textarea>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="recommandations"><i class="fas fa-lightbulb"></i> Recommandations</label>
                        <textarea id="recommandations" name="recommandations" class="form-control" rows="4" placeholder="Recommandations et observations générales..."></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="convocation"><i class="fas fa-file-pdf"></i> Convocation (PDF)</label>
                            <input type="file" id="convocation" name="convocation" class="form-control" accept=".pdf">
                        </div>
                        <div class="form-group">
                            <label for="pv"><i class="fas fa-file-alt"></i> Procès-verbal (PDF)</label>
                            <input type="file" id="pv" name="pv" class="form-control" accept=".pdf">
                        </div>
                        <div class="form-group">
                            <label for="decision"><i class="fas fa-gavel"></i> Décision (PDF)</label>
                            <input type="file" id="decision" name="decision" class="form-control" accept=".pdf">
                        </div>
                    </div>

                    <!-- Sélection des élèves avec liste de présence -->
                    <div class="card">
                        <div class="card-header">
                            <h3><i class="fas fa-users"></i> Sélection des élèves</h3>
                        </div>
                        <div class="card-body scrollable">
                            <?php foreach ($eleves as $eleve): ?>
                                <div class="student-card" id="card_<?php echo $eleve['id']; ?>">
                                    <!-- Ajouter le bouton de suppression ici -->
                                    <button type="button" 
                                            class="delete-btn" 
                                            onclick="supprimerEleve(<?php echo $eleve['id']; ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>

                                    <div class="presence-indicator">
                                        <input type="checkbox" 
                                               name="presence_eleves[<?php echo $eleve['id']; ?>]" 
                                               id="presence_<?php echo $eleve['id']; ?>"
                                               class="presence-checkbox" 
                                               onchange="updatePresenceCount()">
                                        <label for="presence_<?php echo $eleve['id']; ?>" class="presence-label">
                                            <i class="fas fa-user-check"></i> Présent
                                        </label>
                                    </div>
                                    
                                    <div style="margin-right: 120px;">
                                        <label class="checkbox-container">
                                            <input type="checkbox" 
                                                   name="eleves_selected[]" 
                                                   value="<?php echo $eleve['id']; ?>" 
                                                   onchange="toggleStudentDetails(<?php echo $eleve['id']; ?>)">
                                            <span class="checkmark"></span>
                                            <strong><?php echo escape($eleve['prenom'] . ' ' . $eleve['nom']); ?></strong>
                                        </label>
                                        
                                        <div class="student-info">
                                            <div class="info-item">
                                                <i class="fas fa-graduation-cap"></i> <?php echo escape($eleve['classe']); ?>
                                            </div>
                                            <div class="info-item">
                                                <i class="fas fa-layer-group"></i> <?php echo escape($eleve['niveau'] ?? 'N/A'); ?>
                                            </div>
                                            <?php if (!empty($eleve['filiere'])): ?>
                                                <div class="info-item">
                                                    <i class="fas fa-road"></i> <?php echo escape($eleve['filiere']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($eleve['departement'])): ?>
                                                <div class="info-item">
                                                    <i class="fas fa-building"></i> <?php echo escape($eleve['departement']); ?>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Vérifier si responsable existe avant de l'afficher -->
                                            <?php if (!empty($eleve['responsable'])): ?>
                                                <div class="info-item">
                                                    <i class="fas fa-user-shield"></i> <?php echo escape($eleve['responsable']); ?>
                                                </div>
                                            <?php endif; ?>

                                            <div class="info-item">
                                                <i class="fas fa-phone"></i> <?php echo escape($eleve['parent_contact']); ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div id="details_<?php echo $eleve['id']; ?>" style="display: none; margin-top: 1rem; padding-top: 1rem; border-top: 2px dashed #dee2e6;">
                                        <div class="form-group">
                                            <label for="motif_<?php echo $eleve['id']; ?>">
                                                <i class="fas fa-exclamation-triangle"></i> Motif spécifique <span class="required">*</span>
                                            </label>
                                            <textarea id="motif_<?php echo $eleve['id']; ?>" 
                                                    name="motif_<?php echo $eleve['id']; ?>" 
                                                    class="form-control" 
                                                    rows="3" 
                                                    placeholder="Décrivez le motif spécifique pour cet élève..."></textarea>
                                        </div>
                                        <div class="form-group">
                                            <label for="piece_<?php echo $eleve['id']; ?>">
                                                <i class="fas fa-paperclip"></i> Pièce justificative
                                            </label>
                                            <input type="file" 
                                                   id="piece_<?php echo $eleve['id']; ?>" 
                                                   name="piece_<?php echo $eleve['id']; ?>" 
                                                   class="form-control" 
                                                   accept=".pdf,.jpg,.jpeg,.png">
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Sélection des membres du conseil avec liste de présence -->
                    <?php if (!empty($professeurs)): ?>
                    <div class="card">
                        <div class="card-header">
                            <h3><i class="fas fa-chalkboard-teacher"></i> Membres du conseil</h3>
                        </div>
                        <div class="card-body scrollable">
                            <?php foreach ($professeurs as $prof): ?>
                                <div class="teacher-card" id="teacher_card_<?php echo $prof['id']; ?>">
                                    <!-- Ajouter le bouton de suppression ici -->
                                    <button type="button" 
                                            class="delete-btn" 
                                            onclick="supprimerMembre(<?php echo $prof['id']; ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>

                                    <div class="presence-indicator">
                                        <input type="checkbox" 
                                               name="presence_professeurs[<?php echo $prof['id']; ?>]" 
                                               id="presence_prof_<?php echo $prof['id']; ?>"
                                               class="presence-checkbox" 
                                               onchange="updatePresenceCount()">
                                        <label for="presence_prof_<?php echo $prof['id']; ?>" class="presence-label">
                                            <i class="fas fa-user-check"></i> Présent
                                        </label>
                                    </div>
                                    
                                    <div style="margin-right: 120px;">
                                        <label class="checkbox-container">
                                            <input type="checkbox" 
                                                   name="professeurs_selected[]" 
                                                   value="<?php echo $prof['id']; ?>" 
                                                   onchange="toggleTeacherSelection(<?php echo $prof['id']; ?>)">
                                            <span class="checkmark"></span>
                                            <strong><?php echo escape($prof['prenom'] . ' ' . $prof['nom']); ?></strong>
                                        </label>
                                        
                                        <div class="student-info">
                                            <div class="info-item">
                                                <i class="fas fa-book"></i> <?php echo escape($prof['matiere']); ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Autres participants -->
                    <div class="card">
                        <div class="card-header">
                            <h3><i class="fas fa-user-plus"></i> Autres participants</h3>
                        </div>
                        <div class="card-body">
                            <div id="autres_participants_container">
                                <div class="participant-row" style="border: 2px dashed #dee2e6; border-radius: 8px; padding: 1rem; margin-bottom: 1rem;">
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label><i class="fas fa-user"></i> Nom</label>
                                            <input type="text" name="participant_nom[]" class="form-control" placeholder="Nom du participant">
                                        </div>
                                        <div class="form-group">
                                            <label><i class="fas fa-user"></i> Prénom</label>
                                            <input type="text" name="participant_prenom[]" class="form-control" placeholder="Prénom">
                                        </div>
                                        <div class="form-group">
                                            <label><i class="fas fa-briefcase"></i> Fonction</label>
                                            <input type="text" name="participant_fonction[]" class="form-control" placeholder="Ex: Proviseur, CPE, Parent...">
                                        </div>
                                        <div class="form-group">
                                            <label><i class="fas fa-tag"></i> Type</label>
                                            <select name="participant_type[]" class="form-control">
                                                <option value="administration">Administration</option>
                                                <option value="parent">Parent</option>
                                                <option value="autre">Autre</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="text-center">
                                <button type="button" onclick="ajouterParticipant()" class="btn btn-outline-primary">
                                    <i class="fas fa-plus"></i> Ajouter un participant
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Résumé de présence -->
                    <div class="presence-section">
                        <h3><i class="fas fa-clipboard-check"></i> Résumé de présence</h3>
                        <div id="presence-summary">
                            <p><i class="fas fa-info-circle"></i> Sélectionnez des participants pour voir le résumé de présence</p>
                        </div>
                    </div>

                    <div class="text-center">
                        <button type="submit" class="btn btn-success btn-lg">
                            <i class="fas fa-check"></i> Créer le Conseil de Discipline
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal pour ajouter un élève (amélioré) -->
    <div id="modalEleve" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Ajouter un nouvel élève</h3>
                <span class="close" onclick="fermerModalEleve()">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" id="formEleve" onsubmit="submitFormEleve(event)">
                    <input type="hidden" name="action" value="add_student">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="modal_nom"><i class="fas fa-user"></i> Nom <span class="required">*</span></label>
                            <input type="text" id="modal_nom" name="nom" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="modal_prenom"><i class="fas fa-user"></i> Prénom <span class="required">*</span></label>
                            <input type="text" id="modal_prenom" name="prenom" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="modal_niveau"><i class="fas fa-layer-group"></i> Niveau <span class="required">*</span></label>
                            <select id="modal_niveau" name="niveau" class="form-control" required>
                                <option value="">Sélectionner un niveau</option>
                                <option value="Licence">Licence</option>
                                <option value="Master">Master</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="modal_filiere"><i class="fas fa-road"></i> Filière</label>
                            <select id="modal_filiere" name="filiere" class="form-control" disabled>
                                <option value="">Sélectionner une filière</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="modal_classe"><i class="fas fa-graduation-cap"></i> Classe <span class="required">*</span></label>
                            <input type="text" id="modal_classe" name="classe" class="form-control" required placeholder="Ex: Licence 1 Economie.....  ">
                        </div>
                        <div class="form-group">
                            <label for="modal_departement"><i class="fas fa-building"></i> Département</label>
                            <select id="modal_departement" name="departement" class="form-control">
                                <option value="">Sélectionner un département</option>
                                <?php foreach ($departements as $dept): ?>
                                    <option value="<?php echo escape($dept); ?>"><?php echo escape($dept); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="modal_responsable"><i class="fas fa-user-shield"></i> Responsable <span class="required">*</span></label>
                            <select id="modal_responsable" name="responsable" class="form-control" required>
                                <option value="">Sélectionner un responsable</option>
                                <?php foreach ($responsables as $resp): ?>
                                    <option value="<?php echo escape($resp); ?>"><?php echo escape($resp); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="modal_parent_nom"><i class="fas fa-users"></i> Nom du parent/tuteur <span class="required">*</span></label>
                            <input type="text" id="modal_parent_nom" name="parent_nom" class="form-control" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="modal_parent_contact"><i class="fas fa-phone"></i> Contact parent <span class="required">*</span></label>
                            <input type="text" id="modal_parent_contact" name="parent_contact" class="form-control" required placeholder="Téléphone ou email">
                        </div>
                        <div class="form-group">
                            <label for="modal_date_convocation"><i class="fas fa-calendar"></i> Date de convocation</label>
                            <input type="date" id="modal_date_convocation" name="date_convocation" class="form-control">
                        </div>
                    </div>

                    <div class="text-center">
                        <button type="button" class="btn btn-secondary" onclick="fermerModalEleve()">
                            <i class="fas fa-times"></i> Annuler
                        </button>
                        <button type="submit" class="btn btn-success" style="margin-left: 1rem;">
                            <i class="fas fa-check"></i> Ajouter l'élève
                        </button>
                    </div>
                    
                    <div class="refresh-notice">
                        <i class="fas fa-lightbulb"></i> L'élève sera disponible immédiatement après l'ajout pour la sélection dans le conseil.
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal pour ajouter un membre du conseil -->
    <div id="modalMembre" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-tie"></i> Ajouter un membre du conseil</h3>
                <span class="close" onclick="fermerModalMembre()">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" action="" id="formMembre" onsubmit="return true;">
                    <input type="hidden" name="action" value="add_teacher">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="modal_prof_nom"><i class="fas fa-user"></i> Nom <span class="required">*</span></label>
                            <input type="text" id="modal_prof_nom" name="nom" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="modal_prof_prenom"><i class="fas fa-user"></i> Prénom <span class="required">*</span></label>
                            <input type="text" id="modal_prof_prenom" name="prenom" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label for="modal_matiere"><i class="fas fa-book"></i> Matière/Fonction <span class="required">*</span></label>
                            <input type="text" id="modal_matiere" name="matiere" class="form-control" required placeholder="Ex:Responsable departement , Informatique">
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="button" class="btn btn-secondary" onclick="fermerModalMembre()">
                            <i class="fas fa-times"></i> Annuler
                        </button>
                        <button type="submit" class="btn btn-success" style="margin-left: 1rem;">
                            <i class="fas fa-check"></i> Ajouter le membre
                        </button>
                    </div>
                    
                    <div class="refresh-notice">
                        <i class="fas fa-lightbulb"></i> Le membre sera disponible immédiatement après l'ajout pour la sélection dans le conseil.
                    </div>
                </form>
            </div>
        </div>
    </div>

    <style>
        .checkbox-container {
            display: block;
            position: relative;
            padding-left: 35px;
            margin-bottom: 12px;
            cursor: pointer;
            font-size: 16px;
            user-select: none;
        }

        .checkbox-container input {
            position: absolute;
            opacity: 0;
            cursor: pointer;
            height: 0;
            width: 0;
        }

        .checkmark {
            position: absolute;
            top: 0;
            left: 0;
            height: 20px;
            width: 20px;
            background-color: #eee;
            border-radius: 4px;
            transition: all 0.3s ease;
        }

        .checkbox-container:hover input ~ .checkmark {
            background-color: #ccc;
        }

        .checkbox-container input:checked ~ .checkmark {
            background-color: var(--cerap-success);
        }

        .checkmark:after {
            content: "";
            position: absolute;
            display: none;
        }

        .checkbox-container input:checked ~ .checkmark:after {
            display: block;
        }

        .checkbox-container .checkmark:after {
            left: 7px;
            top: 3px;
            width: 5px;
            height: 10px;
            border: solid white;
            border-width: 0 3px 3px 0;
            transform: rotate(45deg);
        }
    </style>

    <script>
     // Variables globales
let selectedStudents = 0;
let presentCount = 0;

// Variables globales pour stocker les éléments supprimés
let elevesSupprimes = new Set();
let membresSupprimes = new Set();

// Charger les éléments supprimés depuis localStorage au chargement de la page
function chargerElementsSupprimes() {
    try {
        const anneeId = new URLSearchParams(window.location.search).get('annee_id');
        const elevesData = localStorage.getItem('eleves_supprimes_' + anneeId);
        const membresData = localStorage.getItem('membres_supprimes_' + anneeId);
        
        if (elevesData) {
            elevesSupprimes = new Set(JSON.parse(elevesData));
            
            // Cacher les éléments supprimés au chargement
            elevesSupprimes.forEach(id => {
                const card = document.getElementById(`card_${id}`);
                if (card) {
                    card.style.display = 'none';
                }
            });
        }
        
        if (membresData) {
            membresSupprimes = new Set(JSON.parse(membresData));
            
            // Cacher les éléments supprimés au chargement
            membresSupprimes.forEach(id => {
                const card = document.getElementById(`teacher_card_${id}`);
                if (card) {
                    card.style.display = 'none';
                }
            });
        }
        
        // Mettre à jour les compteurs
        updateSelectedCount();
        updatePresenceCount();
        
    } catch (e) {
        console.log('Erreur lors du chargement des éléments supprimés:', e);
    }
}

// Sauvegarder les éléments supprimés dans localStorage
function sauvegarderElementsSupprimes() {
    try {
        const anneeId = new URLSearchParams(window.location.search).get('annee_id');
        localStorage.setItem('eleves_supprimes_' + anneeId, JSON.stringify([...elevesSupprimes]));
        localStorage.setItem('membres_supprimes_' + anneeId, JSON.stringify([...membresSupprimes]));
    } catch (e) {
        console.log('Erreur lors de la sauvegarde des éléments supprimés:', e);
    }
}

// Fonctions pour les modals
function ouvrirModalEleve() {
    document.getElementById('modalEleve').style.display = 'block';
    document.getElementById('formEleve').reset();
    // Réinitialiser les selects
    const filiereSelect = document.getElementById('modal_filiere');
    if (filiereSelect) {
        filiereSelect.innerHTML = '<option value="">Sélectionner une filière</option>';
        filiereSelect.disabled = true;
    }
    setTimeout(() => document.getElementById('modal_nom').focus(), 100);
}

function fermerModalEleve() {
    document.getElementById('modalEleve').style.display = 'none';
}

function ouvrirModalMembre() {
    document.getElementById('modalMembre').style.display = 'block';
    document.getElementById('formMembre').reset();
    setTimeout(() => document.getElementById('modal_prof_nom').focus(), 100);
}

function fermerModalMembre() {
    document.getElementById('modalMembre').style.display = 'none';
}

// Fermer les modals en cliquant en dehors ou avec Échap
window.onclick = function(event) {
    const modalEleve = document.getElementById('modalEleve');
    const modalMembre = document.getElementById('modalMembre');
    
    if (event.target === modalEleve) {
        modalEleve.style.display = 'none';
    }
    if (event.target === modalMembre) {
        modalMembre.style.display = 'none';
    }
}

// Gestion des raccourcis clavier
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        fermerModalEleve();
        fermerModalMembre();
    }
    
    if (e.ctrlKey && e.key === 'e') {
        e.preventDefault();
        ouvrirModalEleve();
    }
    
    if (e.ctrlKey && e.key === 'm') {
        e.preventDefault();
        ouvrirModalMembre();
    }
    
    if (e.ctrlKey && e.shiftKey && e.key === 'E') {
        e.preventDefault();
        exportConseilData();
        showNotification('<i class="fas fa-file-export"></i> Données du conseil exportées !', 'success');
    }
});

// Fonction pour afficher/masquer les détails d'un élève
function toggleStudentDetails(eleveId) {
    const checkbox = document.querySelector(`input[name="eleves_selected[]"][value="${eleveId}"]`);
    const details = document.getElementById(`details_${eleveId}`);
    const studentCard = document.getElementById(`card_${eleveId}`);
    
    if (checkbox.checked) {
        details.style.display = 'block';
        studentCard.classList.add('selected');
        selectedStudents++;
    } else {
        details.style.display = 'none';
        studentCard.classList.remove('selected');
        selectedStudents--;
        
        // Réinitialiser les champs
        const motifField = document.getElementById(`motif_${eleveId}`);
        const pieceField = document.getElementById(`piece_${eleveId}`);
        if (motifField) motifField.value = '';
        if (pieceField) pieceField.value = '';
    }
    
    updateSelectedCount();
    updatePresenceSummary();
}

// Fonction pour la sélection des professeurs
function toggleTeacherSelection(profId) {
    const checkbox = document.querySelector(`input[name="professeurs_selected[]"][value="${profId}"]`);
    const teacherCard = document.getElementById(`teacher_card_${profId}`);
    
    if (checkbox.checked) {
        teacherCard.classList.add('selected');
    } else {
        teacherCard.classList.remove('selected');
    }
    
    updatePresenceSummary();
}

// Mettre à jour le compteur de sélectionnés (modifié pour exclure les éléments supprimés)
function updateSelectedCount() {
    const checkboxes = document.querySelectorAll('input[name="eleves_selected[]"]:checked');
    let count = 0;
    
    checkboxes.forEach(checkbox => {
        const id = checkbox.value;
        if (!elevesSupprimes.has(id)) {
            count++;
        }
    });
    
    selectedStudents = count;
    const countElement = document.getElementById('selected-count');
    if (countElement) {
        countElement.textContent = count;
    }
}

// Mettre à jour le compteur de présence
function updatePresenceCount() {
    const presentEleves = document.querySelectorAll('input[name^="presence_eleves"]:checked').length;
    const presentProfesseurs = document.querySelectorAll('input[name^="presence_professeurs"]:checked').length;
    presentCount = presentEleves + presentProfesseurs;
    
    const countElement = document.getElementById('present-count');
    if (countElement) {
        countElement.textContent = presentCount;
    }
    updatePresenceSummary();
}

// Mettre à jour le résumé de présence
function updatePresenceSummary() {
    const summaryElement = document.getElementById('presence-summary');
    if (!summaryElement) return;
    
    const selectedElevesList = [];
    const selectedProfsList = [];
    const presentElevesList = [];
    const presentProfsList = [];

    // Collecter les élèves sélectionnés et présents
    document.querySelectorAll('input[name="eleves_selected[]"]:checked').forEach(cb => {
        const eleveId = cb.value;
        const eleveName = cb.closest('.student-card').querySelector('strong').textContent;
        selectedElevesList.push(eleveName);
        
        const presenceCheckbox = document.getElementById(`presence_${eleveId}`);
        if (presenceCheckbox && presenceCheckbox.checked) {
            presentElevesList.push(eleveName);
        }
    });

    // Collecter les professeurs sélectionnés et présents
    document.querySelectorAll('input[name="professeurs_selected[]"]:checked').forEach(cb => {
        const profId = cb.value;
        const profName = cb.closest('.teacher-card').querySelector('strong').textContent;
        selectedProfsList.push(profName);
        
        const presenceCheckbox = document.getElementById(`presence_prof_${profId}`);
        if (presenceCheckbox && presenceCheckbox.checked) {
            presentProfsList.push(profName);
        }
    });

    // Générer le résumé
    let summary = '<div class="form-row">';
    
    if (selectedElevesList.length > 0) {
        summary += '<div class="form-group">';
        summary += '<h4><i class="fas fa-users"></i> Élèves concernés (' + selectedElevesList.length + ')</h4>';
        summary += '<ul>';
        selectedElevesList.forEach(name => {
            const isPresent = presentElevesList.includes(name);
            summary += `<li>${name} ${isPresent ? '<i class="fas fa-check text-success"></i>' : '<i class="fas fa-times text-danger"></i>'}</li>`;
        });
        summary += '</ul>';
        summary += '</div>';
    }

    if (selectedProfsList.length > 0) {
        summary += '<div class="form-group">';
        summary += '<h4><i class="fas fa-chalkboard-teacher"></i> Membres du conseil (' + selectedProfsList.length + ')</h4>';
        summary += '<ul>';
        selectedProfsList.forEach(name => {
            const isPresent = presentProfsList.includes(name);
            summary += `<li>${name} ${isPresent ? '<i class="fas fa-check text-success"></i>' : '<i class="fas fa-times text-danger"></i>'}</li>`;
        });
        summary += '</ul>';
        summary += '</div>';
    }

    summary += '</div>';

    if (selectedElevesList.length === 0 && selectedProfsList.length === 0) {
        summary = '<p><i class="fas fa-info-circle"></i> Sélectionnez des participants pour voir le résumé de présence</p>';
    }

    summaryElement.innerHTML = summary;
}

// Fonction pour ajouter un participant
function ajouterParticipant() {
    const container = document.getElementById('autres_participants_container');
    const newParticipant = document.createElement('div');
    newParticipant.className = 'participant-row';
    newParticipant.style.cssText = 'border: 2px dashed #dee2e6; border-radius: 8px; padding: 1rem; margin-bottom: 1rem;';
    
    newParticipant.innerHTML = `
        <div class="form-row">
            <div class="form-group">
                <label><i class="fas fa-user"></i> Nom</label>
                <input type="text" name="participant_nom[]" class="form-control" placeholder="Nom du participant">
            </div>
            <div class="form-group">
                <label><i class="fas fa-user"></i> Prénom</label>
                <input type="text" name="participant_prenom[]" class="form-control" placeholder="Prénom">
            </div>
            <div class="form-group">
                <label><i class="fas fa-briefcase"></i> Fonction</label>
                <input type="text" name="participant_fonction[]" class="form-control" placeholder="Ex: Proviseur, CPE, Parent...">
            </div>
            <div class="form-group">
                <label><i class="fas fa-tag"></i> Type</label>
                <select name="participant_type[]" class="form-control">
                    <option value="administration">Administration</option>
                    <option value="parent">Parent</option>
                    <option value="autre">Autre</option>
                </select>
            </div>
        </div>
        <div class="text-center">
            <button type="button" onclick="supprimerParticipant(this)" class="btn btn-sm btn-danger">
                <i class="fas fa-trash"></i> Supprimer
            </button>
        </div>
    `;
    
    container.appendChild(newParticipant);
}

// Fonction pour supprimer un participant
function supprimerParticipant(button) {
    const container = document.getElementById('autres_participants_container');
    if (container.children.length > 1) {
        button.closest('.participant-row').remove();
    } else {
        alert('Vous devez conserver au moins un participant.');
    }
}

// Fonction pour afficher des notifications
function showNotification(message, type = 'info') {
    let icon;
    switch(type) {
        case 'success':
            icon = '<i class="fas fa-check-circle"></i>';
            break;
        case 'danger':
            icon = '<i class="fas fa-exclamation-circle"></i>';
            break;
        case 'warning':
            icon = '<i class="fas fa-exclamation-triangle"></i>';
            break;
        default:
            icon = '<i class="fas fa-info-circle"></i>';
    }
    
    const notification = document.createElement('div');
    notification.className = `alert alert-${type}`;
    notification.innerHTML = `${icon} ${message}`;
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 9999;
        max-width: 400px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        border-radius: 8px;
        animation: slideInRight 0.3s ease;
    `;
    
    document.body.appendChild(notification);
    setTimeout(() => {
        notification.style.animation = 'slideOutRight 0.3s ease forwards';
        setTimeout(() => notification.remove(), 300);
    }, 4000);
}

// Fonction pour supprimer un élève de la liste (avec persistance)
function supprimerEleve(id) {
    if (confirm('Êtes-vous sûr de vouloir retirer cet élève de la liste ?\n\nNote: L\'élève sera masqué de cette page mais restera dans la base de données. Pour le rendre à nouveau visible, utilisez le bouton "Restaurer tout".')) {
        const card = document.getElementById(`card_${id}`);
        if (card) {
            // Ajouter à la liste des supprimés
            elevesSupprimes.add(id.toString());
            sauvegarderElementsSupprimes();
            
            // Décocher si sélectionné
            const checkbox = document.querySelector(`input[name="eleves_selected[]"][value="${id}"]`);
            if (checkbox && checkbox.checked) {
                checkbox.checked = false;
                toggleStudentDetails(id);
            }
            
            // Animation de suppression
            card.style.animation = 'fadeOut 0.3s ease forwards';
            setTimeout(() => {
                card.style.display = 'none';
                updateSelectedCount();
                updatePresenceCount();
                showNotification('<i class="fas fa-check"></i> Élève masqué de la liste.', 'success');
                
                // Afficher le bouton de restauration s'il y a des éléments supprimés
                afficherBoutonRestauration();
            }, 300);
        }
    }
}

// Fonction pour supprimer un membre de la liste (avec persistance)
function supprimerMembre(id) {
    if (confirm('Êtes-vous sûr de vouloir retirer ce membre de la liste ?\n\nNote: Le membre sera masqué de cette page mais restera dans la base de données.')) {
        const card = document.getElementById(`teacher_card_${id}`);
        if (card) {
            // Ajouter à la liste des supprimés
            membresSupprimes.add(id.toString());
            sauvegarderElementsSupprimes();
            
            // Décocher si sélectionné
            const checkbox = document.querySelector(`input[name="professeurs_selected[]"][value="${id}"]`);
            if (checkbox && checkbox.checked) {
                checkbox.checked = false;
                toggleTeacherSelection(id);
            }
            
            // Animation de suppression
            card.style.animation = 'fadeOut 0.3s ease forwards';
            setTimeout(() => {
                card.style.display = 'none';
                updatePresenceCount();
                showNotification('<i class="fas fa-check"></i> Membre masqué de la liste.', 'success');
                
                // Afficher le bouton de restauration s'il y a des éléments supprimés
                afficherBoutonRestauration();
            }, 300);
        }
    }
}

// Fonction pour restaurer tous les éléments supprimés
function restaurerElementsSupprimes() {
    if (confirm('Voulez-vous restaurer tous les éléments masqués ?')) {
        
        // Restaurer les élèves
        elevesSupprimes.forEach(id => {
            const card = document.getElementById(`card_${id}`);
            if (card) {
                card.style.display = 'block';
                card.style.animation = 'fadeIn 0.3s ease';
            }
        });
        
        // Restaurer les membres
        membresSupprimes.forEach(id => {
            const card = document.getElementById(`teacher_card_${id}`);
            if (card) {
                card.style.display = 'block';
                card.style.animation = 'fadeIn 0.3s ease';
            }
        });
        
        // Vider les listes de supprimés
        elevesSupprimes.clear();
        membresSupprimes.clear();
        
        // Supprimer du localStorage
        const anneeId = new URLSearchParams(window.location.search).get('annee_id');
        localStorage.removeItem('eleves_supprimes_' + anneeId);
        localStorage.removeItem('membres_supprimes_' + anneeId);
        
        // Cacher le bouton de restauration
        const boutonRestauration = document.getElementById('bouton-restauration');
        if (boutonRestauration) {
            boutonRestauration.style.display = 'none';
        }
        
        // Mettre à jour les compteurs
        updateSelectedCount();
        updatePresenceCount();
        
        showNotification('<i class="fas fa-undo"></i> Tous les éléments masqués ont été restaurés.', 'info');
    }
}

// Fonction pour afficher le bouton de restauration
function afficherBoutonRestauration() {
    if (elevesSupprimes.size > 0 || membresSupprimes.size > 0) {
        let boutonRestauration = document.getElementById('bouton-restauration');
        
        if (!boutonRestauration) {
            // Créer le bouton s'il n'existe pas
            boutonRestauration = document.createElement('div');
            boutonRestauration.id = 'bouton-restauration';
            boutonRestauration.innerHTML = `
                <div class="alert alert-info text-center" style="margin: 1rem 0;">
                    <i class="fas fa-info-circle"></i> 
                    ${elevesSupprimes.size} élève(s) et ${membresSupprimes.size} membre(s) masqué(s).
                    <button type="button" class="btn btn-sm btn-outline-primary ml-2" onclick="restaurerElementsSupprimes()">
                        <i class="fas fa-undo"></i> Restaurer tout
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger ml-1" onclick="viderElementsSupprimes()">
                        <i class="fas fa-times"></i> Vider définitivement
                    </button>
                </div>
            `;
            
            // Insérer après les boutons d'ajout rapide
            const quickButtons = document.querySelector('.quick-add-buttons');
            if (quickButtons) {
                quickButtons.parentNode.insertBefore(boutonRestauration, quickButtons.nextSibling);
            }
        } else {
            // Mettre à jour le texte
            boutonRestauration.querySelector('.alert').innerHTML = `
                <i class="fas fa-info-circle"></i> 
                ${elevesSupprimes.size} élève(s) et ${membresSupprimes.size} membre(s) masqué(s).
                <button type="button" class="btn btn-sm btn-outline-primary ml-2" onclick="restaurerElementsSupprimes()">
                    <i class="fas fa-undo"></i> Restaurer tout
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger ml-1" onclick="viderElementsSupprimes()">
                    <i class="fas fa-times"></i> Vider définitivement
                </button>
            `;
            boutonRestauration.style.display = 'block';
        }
    }
}

// Fonction pour vider définitivement la liste des éléments supprimés
function viderElementsSupprimes() {
    if (confirm('Êtes-vous sûr de vouloir vider définitivement la liste des éléments masqués ?\n\nCette action ne peut pas être annulée. Les éléments seront à nouveau visibles lors du prochain chargement de la page.')) {
        elevesSupprimes.clear();
        membresSupprimes.clear();
        
        const anneeId = new URLSearchParams(window.location.search).get('annee_id');
        localStorage.removeItem('eleves_supprimes_' + anneeId);
        localStorage.removeItem('membres_supprimes_' + anneeId);
        
        const boutonRestauration = document.getElementById('bouton-restauration');
        if (boutonRestauration) {
            boutonRestauration.style.display = 'none';
        }
        
        showNotification('<i class="fas fa-trash"></i> Liste des éléments masqués vidée.', 'success');
    }
}

// Soumission AJAX du formulaire d'élève

function submitFormEleve(event) {
    event.preventDefault();
    
    // Validation côté client avant soumission
    const form = document.getElementById('formEleve');
    const formData = new FormData(form);
    
    // Debug : Afficher les données qui vont être envoyées
    console.log('=== DONNÉES DU FORMULAIRE ===');
    for (let [key, value] of formData.entries()) {
        console.log(`${key}: "${value}"`);
    }
    
    // Validation manuelle des champs obligatoires côté client
    const requiredFields = {
        'nom': form.querySelector('#modal_nom').value.trim(),
        'prenom': form.querySelector('#modal_prenom').value.trim(),
        'classe': form.querySelector('#modal_classe').value.trim(),
        'niveau': form.querySelector('#modal_niveau').value.trim(),
        'responsable': form.querySelector('#modal_responsable').value.trim(),
        'parent_nom': form.querySelector('#modal_parent_nom').value.trim(),
        'parent_contact': form.querySelector('#modal_parent_contact').value.trim()
    };
    
    console.log('=== VALIDATION CHAMPS OBLIGATOIRES ===');
    let missingFields = [];
    for (let [field, value] of Object.entries(requiredFields)) {
        console.log(`${field}: "${value}" (${value ? 'OK' : 'VIDE'})`);
        if (!value) {
            missingFields.push(field);
        }
    }
    
    if (missingFields.length > 0) {
        alert(`Champs obligatoires manquants : ${missingFields.join(', ')}`);
        return;
    }
    
    // Afficher un indicateur de chargement
    const submitButton = form.querySelector('button[type="submit"]');
    const originalText = submitButton.innerHTML;
    submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Ajout en cours...';
    submitButton.disabled = true;
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        console.log('=== RÉPONSE SERVEUR ===');
        console.log('Status:', response.status);
        console.log('Headers:', response.headers);
        
        if (!response.ok) {
            throw new Error(`Erreur HTTP: ${response.status}`);
        }
        
        return response.text(); // Récupérer d'abord en texte pour debug
    })
    .then(text => {
        console.log('=== CONTENU BRUT DE LA RÉPONSE ===');
        console.log(text);
        
        try {
            const data = JSON.parse(text);
            console.log('=== DONNÉES JSON PARSÉES ===');
            console.log(data);
            
            if (data.success) {
                showNotification('<i class="fas fa-check"></i> Élève ajouté avec succès', 'success');
                fermerModalEleve();
                setTimeout(() => location.reload(), 1000);
            } else {
                throw new Error(data.message || 'Erreur inconnue lors de l\'ajout');
            }
        } catch (parseError) {
            console.error('Erreur parsing JSON:', parseError);
            console.log('Contenu reçu (non-JSON):', text);
            
            // Si ce n'est pas du JSON, c'est peut-être du HTML (erreur PHP ou redirection)
            if (text.includes('Élève') && text.includes('ajouté avec succès')) {
                showNotification('<i class="fas fa-check"></i> Élève ajouté avec succès', 'success');
                fermerModalEleve();
                setTimeout(() => location.reload(), 1000);
            } else {
                throw new Error('Réponse inattendue du serveur');
            }
        }
    })
    .catch(error => {
        console.error('=== ERREUR COMPLÈTE ===');
        console.error(error);
        showNotification('<i class="fas fa-exclamation-circle"></i> ' + error.message, 'danger');
    })
    .finally(() => {
        // Restaurer le bouton
        submitButton.innerHTML = originalText;
        submitButton.disabled = false;
    });
}
// Auto-save du formulaire en cours
function sauvegarderBrouillon() {
    const formData = {
        date_conseil: document.getElementById('date_conseil')?.value || '',
        motif_general: document.getElementById('motif_general')?.value || '',
        recommandations: document.getElementById('recommandations')?.value || '',
        timestamp: new Date().getTime()
    };
    
    try {
        localStorage.setItem('conseil_brouillon', JSON.stringify(formData));
        showNotification('<i class="fas fa-save"></i> Brouillon sauvegardé !', 'info');
    } catch (e) {
        console.log('Impossible de sauvegarder le brouillon');
    }
}

function chargerBrouillon() {
    try {
        const brouillon = localStorage.getItem('conseil_brouillon');
        if (brouillon) {
            const data = JSON.parse(brouillon);
            const now = new Date().getTime();
            
            // Ne charger que si le brouillon a moins de 24h
            if (now - data.timestamp < 24 * 60 * 60 * 1000) {
                if (data.date_conseil && document.getElementById('date_conseil')) {
                    document.getElementById('date_conseil').value = data.date_conseil;
                }
                if (data.motif_general && document.getElementById('motif_general')) {
                    document.getElementById('motif_general').value = data.motif_general;
                }
                if (data.recommandations && document.getElementById('recommandations')) {
                    document.getElementById('recommandations').value = data.recommandations;
                }
                
                showNotification('<i class="fas fa-save"></i> Un brouillon de conseil a été restauré automatiquement.', 'info');
            }
        }
    } catch (e) {
        console.log('Impossible de charger le brouillon');
    }
}

// Fonction d'export des données (placeholder)
function exportConseilData() {
    // Placeholder pour la fonction d'export
    console.log('Export des données du conseil...');
}

// Initialisation du DOM
document.addEventListener('DOMContentLoaded', function() {
    
    // Charger les éléments supprimés
    chargerElementsSupprimes();
    
    // Afficher le bouton de restauration si nécessaire
    if (elevesSupprimes.size > 0 || membresSupprimes.size > 0) {
        afficherBoutonRestauration();
    }
    
    // VALIDATION CIBLÉE : Seulement pour le bouton "Créer le Conseil de Discipline"
    const createConseilButton = document.querySelector('button[type="submit"].btn-success.btn-lg');
    
    if (createConseilButton && createConseilButton.textContent.includes('Créer le Conseil')) {
        createConseilButton.addEventListener('click', function(e) {
            const selectedStudents = document.querySelectorAll('input[name="eleves_selected[]"]:checked');
            
            if (selectedStudents.length === 0) {
                e.preventDefault();
                alert('❌ Vous devez sélectionner au moins un élève pour créer le conseil.');
                return false;
            }

            // Vérifier que chaque élève sélectionné a un motif
            let missingMotif = false;
            let missingMotifNames = [];
            
            selectedStudents.forEach(function(checkbox) {
                const eleveId = checkbox.value;
                const motifField = document.getElementById(`motif_${eleveId}`);
                const eleveName = checkbox.closest('.student-card').querySelector('strong').textContent;
                
                if (!motifField || !motifField.value.trim()) {
                    missingMotif = true;
                    missingMotifNames.push(eleveName);
                    if (motifField) {
                        motifField.style.borderColor = '#dc3545';
                        motifField.style.backgroundColor = '#fdf2f2';
                    }
                }
            });

            if (missingMotif) {
                e.preventDefault();
                alert(`❌ Veuillez saisir un motif pour chaque élève sélectionné.\n\nÉlèves sans motif :\n- ${missingMotifNames.join('\n- ')}`);
                
                const firstMissing = document.querySelector('textarea[style*="border-color: rgb(220, 53, 69)"]');
                if (firstMissing) {
                    firstMissing.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstMissing.focus();
                }
                return false;
            }

            // Confirmation avant soumission
            const confirmMessage = `Êtes-vous sûr de vouloir créer ce conseil avec ${selectedStudents.length} élève(s) ?\n\nÉlèves concernés :\n${Array.from(selectedStudents).map(cb => cb.closest('.student-card').querySelector('strong').textContent).join('\n')}`;
            if (!confirm(confirmMessage)) {
                e.preventDefault();
                return false;
            }
        });
    }

    // AUCUNE VALIDATION sur les autres formulaires
    const formMembre = document.getElementById('formMembre');
    const formEleve = document.getElementById('formEleve');
    
    // S'assurer qu'aucune validation ne s'applique aux formulaires modaux
    if (formMembre) {
        formMembre.addEventListener('submit', function(e) {
            return true; // Laisser passer sans validation
        });
    }
    
    if (formEleve) {
        formEleve.addEventListener('submit', function(e) {
            return true; // Ce formulaire utilise AJAX
        });
    }

    // Configuration des filières par niveau
    const filieres = {
        'Licence': [
            'Droit et Ethique',
            'Droit Privé',
            'Droit public',
            'Management des organisations et des projets',
            'Marketing et Communication',
            'Economie',
            'Systeme informatique ,Reseaux et Télécomunications',
            'Systeme informatique et Logiciel',
            'Agro-Bachelor'
        ],
        'Master': [
            'Droit des Affaires',
            'Droits de l\'homme et Action Humanitaire',
            'Droit public',
            'Droit privé',
            'Relations Internationales et diplomatie',
            'Securité Internationale et Strategie',
            'Gestion des conflits et paix',
            'comptabilité ,Controle et Audit',
            'Etique Economie et Developement Durable',
            'Gouvernance et Responsable Societale des Entreprises',
            'Management des Organisations et des Projets',
            'Banque,Finance et Assurnce',
            'Economie et Statistique',
            'Gestion des territoires et Developpement local'
        ]
    };

    const niveauSelect = document.getElementById('modal_niveau');
    const filiereSelect = document.getElementById('modal_filiere');

    function updateFilieres() {
        if (!niveauSelect || !filiereSelect) return;
        
        const niveau = niveauSelect.value;
        filiereSelect.innerHTML = '<option value="">Sélectionner une filière</option>';
        
        if (niveau && filieres[niveau]) {
            filiereSelect.disabled = false;
            filieres[niveau].forEach(filiere => {
                const option = document.createElement('option');
                option.value = filiere;
                option.textContent = filiere;
                filiereSelect.appendChild(option);
            });
        } else {
            filiereSelect.disabled = true;
        }
    }

    if (niveauSelect) {
        niveauSelect.addEventListener('change', updateFilieres);
        updateFilieres(); // Initialisation
    }

    // Réinitialiser le style des champs lors de la saisie
    document.addEventListener('input', function(e) {
        if (e.target.matches('textarea[id^="motif_"]')) {
            e.target.style.borderColor = '';
            e.target.style.backgroundColor = '';
        }
    });

    // Animations et initialisation
    const cards = document.querySelectorAll('.fade-in');
    cards.forEach((card, index) => {
        card.style.animationDelay = (index * 0.1) + 's';
    });

    // Date par défaut = aujourd'hui
    const dateField = document.getElementById('date_conseil');
    if (dateField && !dateField.value) {
        const today = new Date().toISOString().split('T')[0];
        dateField.value = today;
    }

    // Charger un brouillon s'il existe
    chargerBrouillon();

    // Initialiser les compteurs
    selectedStudents = document.querySelectorAll('input[name="eleves_selected[]"]:checked').length;
    updateSelectedCount();
    updatePresenceCount();
    
    // Auto-save périodique du brouillon (toutes les 30 secondes)
    setInterval(() => {
        const dateConseil = document.getElementById('date_conseil')?.value;
        const motifGeneral = document.getElementById('motif_general')?.value;
        const recommandations = document.getElementById('recommandations')?.value;
        
        if (dateConseil || motifGeneral || recommandations) {
            sauvegarderBrouillon();
        }
    }, 30000);
    
    // Message d'aide pour les raccourcis
    console.log('💡 Raccourcis disponibles:\n- Ctrl+E : Ajouter un élève\n- Ctrl+M : Ajouter un membre\n- Échap : Fermer les modals\n- Ctrl+Shift+E : Exporter les données');
});
   </script>
</body>
</html>