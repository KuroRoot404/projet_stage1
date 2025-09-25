<?php
require_once 'includes/db.php';

$annee_id = (int)($_GET['annee_id'] ?? 0);
$message = '';
$messageType = '';
$search_term = trim($_GET['search'] ?? '');
$search_type = $_GET['search_type'] ?? 'all';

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

// Récupération des statistiques
try {
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(DISTINCT e.id) as nb_eleves,
            COUNT(DISTINCT p.id) as nb_professeurs,
            COUNT(DISTINCT c.id) as nb_conseils,
            COUNT(DISTINCT ec.eleve_id) as nb_eleves_conseils
        FROM annees_scolaires a
        LEFT JOIN eleves e ON a.id = e.annee_id
        LEFT JOIN professeurs p ON a.id = p.annee_id
        LEFT JOIN conseils c ON a.id = c.annee_id
        LEFT JOIN eleve_conseil ec ON c.id = ec.conseil_id
        WHERE a.id = ?
    ");
    $stmt->execute([$annee_id]);
    $stats = $stmt->fetch();
    
    // S'assurer que les valeurs sont des entiers
    $stats = [
        'nb_eleves' => (int)($stats['nb_eleves'] ?? 0),
        'nb_professeurs' => (int)($stats['nb_professeurs'] ?? 0),
        'nb_conseils' => (int)($stats['nb_conseils'] ?? 0),
        'nb_eleves_conseils' => (int)($stats['nb_eleves_conseils'] ?? 0)
    ];
} catch (PDOException $e) {
    $stats = ['nb_eleves' => 0, 'nb_professeurs' => 0, 'nb_conseils' => 0, 'nb_eleves_conseils' => 0];
}

// Récupération de TOUS les conseils avec recherche - CORRIGÉ
try {
    $sql = "
        SELECT c.*, 
               COUNT(DISTINCT ec.eleve_id) as nb_eleves_concernes,
               COUNT(DISTINCT pc.professeur_id) as nb_professeurs_presents,
               GROUP_CONCAT(DISTINCT CONCAT(e.nom, ' ', e.prenom) ORDER BY e.nom, e.prenom SEPARATOR ', ') as eleves_noms,
               GROUP_CONCAT(DISTINCT CONCAT(prof.nom, ' ', prof.prenom) ORDER BY prof.nom, prof.prenom SEPARATOR ', ') as professeurs_noms
        FROM conseils c
        LEFT JOIN eleve_conseil ec ON c.id = ec.conseil_id
        LEFT JOIN eleves e ON ec.eleve_id = e.id AND e.annee_id = ?
        LEFT JOIN prof_conseil pc ON c.id = pc.conseil_id
        LEFT JOIN professeurs prof ON pc.professeur_id = prof.id AND prof.annee_id = ?
        WHERE c.annee_id = ?
    ";
    
    $params = [$annee_id, $annee_id, $annee_id];
    
    // Ajout de la recherche - CORRIGÉ
    if (!empty($search_term)) {
        switch ($search_type) {
            case 'eleve':
                $sql .= " AND c.id IN (
                    SELECT DISTINCT ec2.conseil_id 
                    FROM eleve_conseil ec2 
                    JOIN eleves e2 ON ec2.eleve_id = e2.id 
                    WHERE e2.annee_id = ?
                    AND (LOWER(e2.nom) LIKE LOWER(?) OR LOWER(e2.prenom) LIKE LOWER(?) OR LOWER(CONCAT(e2.nom, ' ', e2.prenom)) LIKE LOWER(?))
                )";
                $search_param = '%' . $search_term . '%';
                $params = array_merge($params, [$annee_id, $search_param, $search_param, $search_param]);
                break;
                
            case 'motif':
                $sql .= " AND (LOWER(c.motif) LIKE LOWER(?) OR LOWER(c.motif_general) LIKE LOWER(?))";
                $search_param = '%' . $search_term . '%';
                $params = array_merge($params, [$search_param, $search_param]);
                break;
                
            case 'date':
                // Recherche par date - accepter plusieurs formats
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $search_term)) {
                    $sql .= " AND DATE(c.date_conseil) = ?";
                    $params[] = $search_term;
                } elseif (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $search_term)) {
                    // Format DD/MM/YYYY
                    $date_parts = explode('/', $search_term);
                    $formatted_date = $date_parts[2] . '-' . $date_parts[1] . '-' . $date_parts[0];
                    $sql .= " AND DATE(c.date_conseil) = ?";
                    $params[] = $formatted_date;
                } else {
                    // Recherche partielle dans la date
                    $sql .= " AND DATE_FORMAT(c.date_conseil, '%d/%m/%Y') LIKE ?";
                    $params[] = '%' . $search_term . '%';
                }
                break;
                
            case 'all':
            default:
                $sql .= " AND (
                    LOWER(c.motif) LIKE LOWER(?) OR 
                    LOWER(c.motif_general) LIKE LOWER(?) OR 
                    LOWER(c.autres_participants) LIKE LOWER(?) OR
                    DATE_FORMAT(c.date_conseil, '%d/%m/%Y') LIKE ? OR
                    c.id IN (
                        SELECT DISTINCT ec3.conseil_id 
                        FROM eleve_conseil ec3 
                        JOIN eleves e3 ON ec3.eleve_id = e3.id 
                        WHERE e3.annee_id = ?
                        AND (LOWER(e3.nom) LIKE LOWER(?) OR LOWER(e3.prenom) LIKE LOWER(?) OR LOWER(CONCAT(e3.nom, ' ', e3.prenom)) LIKE LOWER(?))
                    )
                )";
                $search_param = '%' . $search_term . '%';
                $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $annee_id, $search_param, $search_param, $search_param]);
                break;
        }
    }
    
    $sql .= " GROUP BY c.id ORDER BY c.date_conseil DESC, c.id DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tous_les_conseils = $stmt->fetchAll();
    
    // Nettoyer les résultats
    foreach ($tous_les_conseils as &$conseil) {
        $conseil['nb_eleves_concernes'] = (int)($conseil['nb_eleves_concernes'] ?? 0);
        $conseil['nb_professeurs_presents'] = (int)($conseil['nb_professeurs_presents'] ?? 0);
        $conseil['eleves_noms'] = trim($conseil['eleves_noms'] ?? '');
        $conseil['professeurs_noms'] = trim($conseil['professeurs_noms'] ?? '');
    }
} catch (PDOException $e) {
    $tous_les_conseils = [];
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

// Récupération des élèves ayant passé en conseils
try {
    $stmt = $pdo->prepare("
        SELECT 
            e.id,
            e.nom,
            e.prenom,
            e.classe,
            e.niveau,
            e.filiere,
            e.departement,
            e.responsable,
            e.parent_nom,
            e.parent_contact,
            e.date_convocation,
            e.annee_id,
            COUNT(DISTINCT ec.conseil_id) as nb_conseils,
            MAX(c.date_conseil) as dernier_conseil,
            MIN(c.date_conseil) as premier_conseil
        FROM eleves e
        INNER JOIN eleve_conseil ec ON e.id = ec.eleve_id
        INNER JOIN conseils c ON ec.conseil_id = c.id 
        WHERE e.annee_id = ?
        GROUP BY 
            e.id,
            e.nom,
            e.prenom,
            e.classe,
            e.niveau,
            e.filiere,
            e.departement,
            e.responsable,
            e.parent_nom,
            e.parent_contact,
            e.date_convocation,
            e.annee_id
        ORDER BY dernier_conseil DESC, e.nom, e.prenom
    ");
    $stmt->execute([$annee_id]);
    $eleves_conseils_raw = $stmt->fetchAll();
    
    // Nettoyer et sécuriser les résultats
    $eleves_conseils = [];
    foreach ($eleves_conseils_raw as $eleve_raw) {
        $eleve_clean = [
            'id' => (int)($eleve_raw['id'] ?? 0),
            'nom' => trim($eleve_raw['nom'] ?? ''),
            'prenom' => trim($eleve_raw['prenom'] ?? ''),
            'classe' => trim($eleve_raw['classe'] ?? ''),
            'niveau' => trim($eleve_raw['niveau'] ?? ''),
            'filiere' => trim($eleve_raw['filiere'] ?? ''),
            'departement' => trim($eleve_raw['departement'] ?? ''),
            'responsable' => trim($eleve_raw['responsable'] ?? ''),
            'parent_nom' => trim($eleve_raw['parent_nom'] ?? ''),
            'parent_contact' => trim($eleve_raw['parent_contact'] ?? ''),
            'date_convocation' => $eleve_raw['date_convocation'] ?? null,
            'annee_id' => (int)($eleve_raw['annee_id'] ?? 0),
            'nb_conseils' => (int)($eleve_raw['nb_conseils'] ?? 0),
            'dernier_conseil' => $eleve_raw['dernier_conseil'] ?? null,
            'premier_conseil' => $eleve_raw['premier_conseil'] ?? null
        ];
        
        // Validation supplémentaire
        if ($eleve_clean['id'] > 0 && !empty($eleve_clean['nom']) && !empty($eleve_clean['prenom'])) {
            $eleves_conseils[] = $eleve_clean;
        }
    }
} catch (PDOException $e) {
    error_log("Erreur requête élèves conseils: " . $e->getMessage());
    $eleves_conseils = [];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo escape($annee['libelle']); ?> | Conseils de Discipline</title>
    <link rel="icon" type="image/png" href="assets/images/CJ.png"> <!-- Ajout du logo -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Couleurs CERAP inspirées */
        :root {
            --cerap-blue: #1a3b5c; /* Bleu marine principal */
            --cerap-gold: #c8aa6e; /* Doré/Or */
            --cerap-light-blue: #2c5aa0; /* Bleu plus clair */
            --cerap-white: #ffffff;
            --cerap-light-gray: #f5f5f5;
            --cerap-dark-gray: #333333;
            --cerap-success: #28a745; /* Vert pour les actions positives */
            --cerap-warning: #ffc107; /* Jaune pour les alertes */
            --cerap-danger: #dc3545; /* Rouge pour les erreurs */
        }

        .eleve-detail-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 0;
            border: none;
            border-radius: 8px;
            width: 80%;
            max-width: 900px;
            max-height: 85vh;
            overflow-y: auto;
        }
        .modal-header {
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--cerap-blue) 0%, var(--cerap-light-blue) 100%);
            color: white;
            border-radius: 8px 8px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .close {
            color: white;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            border: none;
            background: none;
        }
        .close:hover { opacity: 0.7; }
        .modal-body {
            padding: 1.5rem;
        }
        .detail-section {
            margin-bottom: 2rem;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            overflow: hidden;
        }
        .detail-section-header {
            background-color: var(--cerap-light-gray);
            padding: 1rem;
            font-weight: bold;
            color: var(--cerap-dark-gray);
            border-bottom: 1px solid #dee2e6;
        }
        .detail-section-content {
            padding: 1rem;
        }
        .conseil-item {
            border-left: 4px solid var(--cerap-light-blue);
            margin-bottom: 1rem;
            padding: 1rem;
            background-color: #f8f9ff;
            border-radius: 4px;
        }
        .conseil-date {
            font-weight: bold;
            color: var(--cerap-light-blue);
            margin-bottom: 0.5rem;
        }
        .conseil-motif {
            margin-bottom: 0.5rem;
        }
        .conseil-files {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        .file-link {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            background-color: #e9ecef;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.875rem;
            color: #495057;
        }
        .file-link:hover {
            background-color: #dee2e6;
        }
        .search-section {
            background: linear-gradient(135deg, var(--cerap-light-gray) 0%, #e9ecef 100%);
            padding: 2rem;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        .search-form {
            display: flex;
            gap: 1rem;
            align-items: end;
            flex-wrap: wrap;
        }
        .search-group {
            flex: 1;
            min-width: 200px;
        }
        .conseil-card {
            border-left: 4px solid var(--cerap-success);
            margin-bottom: 1rem;
            padding: 1rem;
            background-color: #f8fff9;
            border-radius: 4px;
            transition: all 0.3s ease;
        }
        .conseil-card:hover {
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .conseil-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        .conseil-date-badge {
            background: var(--cerap-success);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: bold;
        }
        .conseil-eleves {
            margin: 0.5rem 0;
            padding: 0.5rem;
            background-color: rgba(40, 167, 69, 0.1);
            border-radius: 4px;
        }
        .search-results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        .clear-search {
            color: var(--cerap-danger);
            text-decoration: none;
            font-size: 0.9rem;
        }
        .clear-search:hover {
            text-decoration: underline;
        }
        .fade-in {
            opacity: 1;
            animation: fadeIn 0.5s ease-in;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .badge {
            display: inline-block;
            padding: 0.25em 0.6em;
            font-size: 0.75em;
            font-weight: 700;
            line-height: 1;
            text-align: center;
            white-space: nowrap;
            vertical-align: baseline;
            border-radius: 0.25rem;
        }
        .badge-primary { color: #fff; background-color: var(--cerap-light-blue); }
        .badge-secondary { color: #fff; background-color: #6c757d; }
        .badge-success { color: #fff; background-color: var(--cerap-success); }
        .badge-info { color: #fff; background-color: #17a2b8; }
        .form-control:focus {
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(44, 90, 160, 0.25);
        }
        .alert {
            padding: 0.75rem 1.25rem;
            margin-bottom: 1rem;
            border: 1px solid transparent;
            border-radius: 0.25rem;
        }
        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }

        /* Header global - CERAP Style */
        header {
            background: linear-gradient(135deg, var(--cerap-blue) 0%, var(--cerap-light-blue) 100%);
            padding: 1rem 2rem;
            color: var(--cerap-white);
            position: relative;
        }

        /* Conteneur principal du header */
        .header-content {
            display: flex;
            justify-content: space-between; /* Espacement entre les éléments */
            align-items: center;
            position: relative;
        }

        /* Navigation à gauche */
        .nav-links {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .nav-links a {
            color: var(--cerap-white);
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .nav-links a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }

        .nav-links .btn-success {
            background-color: var(--cerap-success);
            border: none;
        }

        .nav-links .btn-success:hover {
            background-color: #218838;
        }

        /* Logo centré */
        .logo-center {
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
        }

        .logo-center img {
            max-width: 90px;
            height: auto;
            display: block;
            margin: 0 auto;
            border-radius: 8px;
            border: 2px solid var(--cerap-gold);
        }

        /* Titre à droite */
        .site-name {
            text-align: right;
        }

        .site-name h1 {
            margin: 0;
            font-size: 1.5rem;
            color: var(--cerap-white);
        }

        .site-name p {
            margin: 0;
            font-size: 1rem;
            opacity: 0.9;
            color: var(--cerap-gold);
        }

        @media (max-width: 768px) {
            .search-form {
                flex-direction: column;
            }
            .search-group {
                min-width: 100%;
            }
            .conseil-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
            .header-content {
                flex-direction: column;
                gap: 1rem;
            }
            .logo-center {
                position: static;
                transform: none;
            }
            .site-name {
                text-align: center;
            }
        }

        /* Personnalisation des boutons avec les couleurs CERAP */
        .btn-primary {
            background-color: #fff;
            border: 1px solid var(--cerap-blue);
            color: var(--cerap-blue);
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background-color: var(--cerap-blue);
            color: #fff;
            box-shadow: 0 2px 8px rgba(26, 59, 92, 0.3);
            transform: translateY(-1px);
        }

        .btn-success {
            background-color: var(--cerap-success);
            border-color: var(--cerap-success);
        }

        .btn-info {
            background-color: #fff;
            border: 1px solid #17a2b8;
            color: #17a2b8;
            transition: all 0.3s ease;
        }

        .btn-info:hover {
            background-color: #17a2b8;
            color: #fff ;
            box-shadow: 0 2px 8px rgba(23, 162, 184, 0.3);
            transform: translateY(-1px);
        }

        .btn-outline-primary {
            color: var(--cerap-light-blue);
            border-color: var(--cerap-light-blue);
        }

        .btn-outline-primary:hover {
            background-color: var(--cerap-light-blue);
            border-color: var(--cerap-light-blue);
        }

        .eleve-info {
            margin: 5px 0;
            padding: 5px;
            border-left: 3px solid var(--cerap-light-blue);
            background-color: rgba(44, 90, 160, 0.05);
        }

        .eleve-info .badge {
            margin: 0 5px;
        }

        .eleve-info small {
            margin-left: 10px;
        }

        /* Bouton de génération de convocation */
        .convocation-btn {
            padding: 1rem 2rem;
            font-size: 1rem;
            font-weight: bold;
            border-radius: 10px;
            transition: all 0.3s ease;
            background: linear-gradient(135deg, var(--cerap-blue), var(--cerap-light-blue));
            color: white;
            border: none;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.2);
            display: inline-block;
            text-decoration: none;
        }

        .convocation-btn i {
            display: block;
            margin-bottom: 0.3rem;
            font-size: 1.5em;
        }

        .my-5 {
            margin-top: 2rem !important;
            margin-bottom: 2rem !important;
        }
    </style> 
</head>
<body>
<header>
    <div class="header-content">
        
        <!-- Nom à gauche -->
        <div class="site-name">
            <h1><i class="fas fa-book"></i> Conseils de Discipline</h1>
            <p>Dashboard - Année <?php echo escape($annee['libelle']); ?></p>
        </div>

        <!-- Logo centré -->
        <div class="logo-center">
            <img src="assets/images/CJ.png" alt="Logo de l'entreprise">
        </div>

        <!-- Boutons à droite -->
        <nav class="nav-links">
            <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
            <a href="creer_conseil.php?annee_id=<?php echo $annee_id; ?>" class="btn btn-success btn-sm">
                <i class="fas fa-balance-scale"></i> Nouveau Conseil
            </a>
        </nav>
        
    </div>
</header>



    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> fade-in">
                <?php echo escape($message); ?>
            </div>
        <?php endif; ?>

        <!-- Statistiques -->
        <div class="stats-grid fade-in">
            <div class="stat-card">
                <span class="stat-number"><?php echo $stats['nb_eleves']; ?></span>
                <span class="stat-label"><i class="fas fa-users"></i> Élèves inscrits</span>
            </div>
            <div class="stat-card">
                <span class="stat-number"><?php echo $stats['nb_professeurs']; ?></span>
                <span class="stat-label"><i class="fas fa-user-tie"></i> Membres</span>
            </div>
            <div class="stat-card">
                <span class="stat-number"><?php echo $stats['nb_conseils']; ?></span>
                <span class="stat-label"><i class="fas fa-balance-scale"></i> Conseils tenus</span>
            </div>
            <div class="stat-card">
                <span class="stat-number"><?php echo $stats['nb_eleves_conseils']; ?></span>
                <span class="stat-label"><i class="fas fa-bullseye"></i> Élèves en conseils</span>
            </div>
        </div>

        <!-- Section de recherche -->
        <div class="search-section fade-in">
            <h2><i class="fas fa-search"></i> Recherche dans les conseils</h2>
            <form method="GET" action="" class="search-form" id="searchForm">
                <input type="hidden" name="annee_id" value="<?php echo $annee_id; ?>">
                
                <div class="search-group">
                    <label for="search">Terme de recherche :</label>
                    <input type="text" id="search" name="search" class="form-control" 
                           value="<?php echo escape($search_term); ?>" 
                           placeholder="Nom d'élève, motif, etc."
                           autocomplete="off">
                </div>
                
                <div class="search-group" style="flex: 0.7;">
                    <label for="search_type">Type de recherche :</label>
                    <select id="search_type" name="search_type" class="form-control">
                        <option value="all" <?php echo $search_type === 'all' ? 'selected' : ''; ?>>Tout</option>
                        <option value="eleve" <?php echo $search_type === 'eleve' ? 'selected' : ''; ?>>Nom d'élève</option>
                        <option value="motif" <?php echo $search_type === 'motif' ? 'selected' : ''; ?>>Motif</option>
                        <option value="date" <?php echo $search_type === 'date' ? 'selected' : ''; ?>>Date</option>
                    </select>
                </div>
                
                <div style="flex: 0.3;">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Rechercher</button>
                </div>
            </form>
            
            <?php if ($search_type === 'date'): ?>
            <small class="text-muted">
                <i class="fas fa-lightbulb"></i> Formats acceptés pour la date : AAAA-MM-JJ, JJ/MM/AAAA ou recherche partielle (ex: "2024", "01/2024")
            </small>
            <?php endif; ?>
        </div>

        <!-- Tous les conseils -->
        <div class="card fade-in">
            <div class="card-header">
                <div class="search-results-header">
                    <h2><i class="fas fa-balance-scale"></i> Tous les conseils effectués (<?php echo count($tous_les_conseils); ?>)</h2>
                    <?php if (!empty($search_term)): ?>
                        <div>
                            <span class="badge badge-info">
                                Recherche: "<?php echo escape($search_term); ?>" 
                                (<?php 
                                    $types = [
                                        'all' => 'Tout',
                                        'eleve' => 'Élève',
                                        'motif' => 'Motif',
                                        'date' => 'Date'
                                    ];
                                    echo $types[$search_type] ?? 'Tout';
                                ?>)
                            </span>
                            <a href="?annee_id=<?php echo $annee_id; ?>" class="clear-search ml-2"><i class="fas fa-times"></i> Effacer</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($tous_les_conseils)): ?>
                    <?php if (!empty($search_term)): ?>
                        <div class="text-center">
                            <p class="text-muted">Aucun conseil trouvé pour cette recherche.</p>
                            <a href="?annee_id=<?php echo $annee_id; ?>" class="btn btn-secondary">Voir tous les conseils</a>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center">Aucun conseil n'a encore été tenu pour cette année.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <?php foreach ($tous_les_conseils as $conseil): ?>
                        <div class="conseil-card">
                            <div class="conseil-header">
                                <div class="conseil-date-badge">
                                    <i class="fas fa-calendar-alt"></i> <?php echo formatDate($conseil['date_conseil']); ?>
                                </div>
                                <div>
                                    <span class="badge badge-primary mr-1">
                                        <?php echo $conseil['nb_eleves_concernes']; ?> élève(s)
                                    </span>
                                    <span class="badge badge-success mr-1">
                                        <?php echo $conseil['nb_professeurs_presents']; ?> membre(s)
                                    </span>
                                    <?php
                                    $files = 0;
                                    if (!empty($conseil['convocation'])) $files++;
                                    if (!empty($conseil['pv'])) $files++;
                                    if (!empty($conseil['decision'])) $files++;
                                    if (!empty($conseil['piece_justificative'])) $files++;
                                    ?>
                                    <span class="badge badge-info">
                                        <i class="fas fa-paperclip"></i> <?php echo $files; ?> fichier(s)
                                    </span>
                                </div>
                            </div>

                            <?php if (!empty($conseil['eleves_noms'])): ?>
                                <div class="conseil-eleves">
                                    <strong><i class="fas fa-users"></i> Élèves concernés :</strong> 
                                    <div class="eleves-liste">
                                        <?php
                                        $stmt = $pdo->prepare("
                                            SELECT e.* 
                                            FROM eleves e 
                                            LEFT JOIN eleve_conseil ec ON e.id = ec.eleve_id 
                                            WHERE ec.conseil_id = ?
                                        ");
                                        $stmt->execute([$conseil['id']]);
                                        $eleves_conseil = $stmt->fetchAll();
                                        
                                        foreach($eleves_conseil as $eleve): ?>
                                            <div class="eleve-info">
                                                <span class="text-primary"><?php echo escape($eleve['nom'] . ' ' . $eleve['prenom']); ?></span>
                                                <?php if (!empty($eleve['classe'])): ?>
                                                    <span class="badge badge-secondary"><?php echo escape($eleve['classe']); ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($eleve['departement'])): ?>
                                                    <span class="badge badge-info"><?php echo escape($eleve['departement']); ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($eleve['responsable'])): ?>
                                                    <small class="text-muted"><i class="fas fa-user-shield"></i> <?php echo escape($eleve['responsable']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="row">
                                <div class="col-md-6">
                                    <strong><i class="fas fa-clipboard-list"></i> Motif spécifique :</strong><br>
                                    <span class="text-muted"><?php echo escape($conseil['motif'] ?? 'Non spécifié'); ?></span>
                                </div>
                                <div class="col-md-6">
                                    <strong><i class="fas fa-folder"></i> Motif général :</strong><br>
                                    <span class="text-muted"><?php echo escape($conseil['motif_general']) ?: 'Non spécifié'; ?></span>
                                </div>
                            </div>

                            <?php if (!empty($conseil['professeurs_noms'])): ?>
                                <div class="mt-2">
                                    <strong><i class="fas fa-user-tie"></i> Membres présents :</strong> 
                                    <span class="text-success"><?php echo escape($conseil['professeurs_noms']); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($conseil['autres_participants'])): ?>
                                <div class="mt-1">
                                    <strong><i class="fas fa-user-friends"></i> Autres participants :</strong> 
                                    <span class="text-info"><?php echo escape($conseil['autres_participants']); ?></span>
                                </div>
                            <?php endif; ?>

                            <!-- Fichiers -->
                            <?php if ($files > 0): ?>
                                <div class="conseil-files mt-2">
                                    <strong><i class="fas fa-paperclip"></i> Fichiers :</strong>
                                    <?php if (!empty($conseil['convocation'])): ?>
                                        <a href="uploads/<?php echo escape($conseil['convocation']); ?>" 
                                           target="_blank" class="file-link"><i class="fas fa-envelope"></i> Convocation</a>
                                    <?php endif; ?>
                                    <?php if (!empty($conseil['pv'])): ?>
                                        <a href="uploads/<?php echo escape($conseil['pv']); ?>" 
                                           target="_blank" class="file-link"><i class="fas fa-file-alt"></i> PV</a>
                                    <?php endif; ?>
                                    <?php if (!empty($conseil['decision'])): ?>
                                        <a href="uploads/<?php echo escape($conseil['decision']); ?>" 
                                           target="_blank" class="file-link"><i class="fas fa-balance-scale"></i> Décision</a>
                                    <?php endif; ?>
                                    <?php if (!empty($conseil['piece_justificative'])): ?>
                                        <a href="uploads/<?php echo escape($conseil['piece_justificative']); ?>" 
                                           target="_blank" class="file-link"><i class="fas fa-file"></i> Pièce justificative</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div class="mt-3 text-right">
                                <a href="voir_conseil.php?id=<?php echo $conseil['id']; ?>" class="btn btn-info btn-sm">
                                    <i class="fas fa-eye"></i> Voir détails
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Élèves ayant passé en conseils -->
        <?php if (!empty($eleves_conseils)): ?>
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-bullseye"></i> Élèves ayant passé en conseils (<?php echo count($eleves_conseils); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Élève</th>
                                <th>Classe</th>
                                <th>Département</th>
                                <th>Responsable</th>
                                <th>Nombre de conseils</th>
                                <th>Premier conseil</th>
                                <th>Dernier conseil</th>
                                <th>Parent/Contact</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eleves_conseils as $eleve): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo escape($eleve['nom'] . ' ' . $eleve['prenom']); ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge badge-secondary"><?php echo escape($eleve['classe']); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?php echo escape($eleve['departement']); ?></span>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?php echo escape($eleve['responsable']); ?></small>
                                    </td>
                                    <td>
                                        <span class="text-primary font-weight-bold">
                                            <?php echo $eleve['nb_conseils']; ?> conseil<?php echo $eleve['nb_conseils'] > 1 ? 's' : ''; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <i class="fas fa-calendar-alt"></i> <?php echo formatDate($eleve['premier_conseil']); ?>
                                        </small>
                                    </td>
                                    <td>
                                        <small class="text-warning">
                                            <i class="fas fa-calendar-alt"></i> <?php echo formatDate($eleve['dernier_conseil']); ?>
                                        </small>
                                    </td>
                                    <td>
                                        <small>
                                            <?php echo escape($eleve['parent_nom']); ?><br>
                                            <span class="text-muted"><?php echo escape($eleve['parent_contact']); ?></span>
                                        </small>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-info" 
                                                onclick="voirDetailsEleve(<?php echo $eleve['id']; ?>)">
                                            <i class="fas fa-eye"></i> Voir détails
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Liste des élèves -->
        <?php if (!empty($eleves)): ?>
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-users"></i> Liste des élèves (<?php echo count($eleves); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Nom</th>
                                <th>Prénom</th>
                                <th>Classe</th>
                                <th>Département</th>
                                <th>Responsable</th>
                                <th>Parent/Tuteur</th>
                                <th>Contact</th>
                                <th>Date convocation</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eleves as $eleve): ?>
                                <tr>
                                    <td><?php echo escape($eleve['nom']); ?></td>
                                    <td><?php echo escape($eleve['prenom']); ?></td>
                                    <td><span class="badge badge-secondary"><?php echo escape($eleve['classe']); ?></span></td>
                                    <td><span class="badge badge-info"><?php echo escape($eleve['departement']); ?></span></td>
                                    <td><small class="text-muted"><?php echo escape($eleve['responsable']); ?></small></td>
                                    <td><?php echo escape($eleve['parent_nom']); ?></td>
                                    <td><?php echo escape($eleve['parent_contact']); ?></td>
                                    <td><?php echo formatDate($eleve['date_convocation']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Liste des professeurs/membres -->
        <?php if (!empty($professeurs)): ?>
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-user-tie"></i> Liste des membres du conseil (<?php echo count($professeurs); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Nom</th>
                                <th>Prénom</th>
                                <th>Fonction</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($professeurs as $prof): ?>
                                <tr>
                                    <td><?php echo escape($prof['nom']); ?></td>
                                    <td><?php echo escape($prof['prenom']); ?></td>
                                    <td><span class="badge badge-success"><?php echo escape($prof['matiere']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Bouton de génération de convocation -->
        <div class="text-center my-5">
            <?php if (!empty($eleve) && !empty($conseil)): ?>
                <a href="generer_convocation.php?conseil_id=<?php echo $conseil['id']; ?>&eleve_id=<?php echo $eleve['id']; ?>" 
                   class="btn btn-primary convocation-btn" 
                   target="_blank">
                    <i class="fas fa-file-pdf mb-2"></i><br>
                    Générer une convocation
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal pour les détails d'un élève -->
    <div id="eleveModal" class="eleve-detail-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Détails de l'élève</h2>
                <button class="close" onclick="fermerModal()">&times;</button>
            </div>
            <div class="modal-body" id="modalBody">
                <div class="text-center">
                    <div class="spinner-border" role="status">
                        <span class="sr-only">Chargement...</span>
                    </div>
                    <p>Chargement des informations...</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Fonction pour afficher les détails d'un élève - CORRIGÉE
        function voirDetailsEleve(eleveId) {
            const modal = document.getElementById('eleveModal');
            const modalBody = document.getElementById('modalBody');
            const modalTitle = document.getElementById('modalTitle');
            
            // Afficher le modal avec un indicateur de chargement
            modalBody.innerHTML = '<div class="text-center"><p>Chargement des informations...</p></div>';
            modal.style.display = 'block';
            
            // Alternative : utiliser les données déjà chargées au lieu de l'AJAX
            // Récupération directe des données depuis PHP
            const eleveData = <?php echo json_encode($eleves_conseils); ?>;
            const eleve = eleveData.find(e => e.id == eleveId);
            
            if (eleve) {
                modalTitle.innerHTML = `<i class="fas fa-users"></i> ${eleve.prenom} ${eleve.nom}`;
                
                let html = `
                    <div class="detail-section">
                        <div class="detail-section-header"><i class="fas fa-clipboard-list"></i> Informations générales</div>
                        <div class="detail-section-content">
                            <div class="row">
                                <div class="col-md-6">
                                    <strong>Nom complet :</strong> ${eleve.nom} ${eleve.prenom}<br>
                                    <strong>Classe :</strong> <span class="badge badge-secondary">${eleve.classe}</span>
                                </div>
                                <div class="col-md-6">
                                    <strong>Parent/Tuteur :</strong> ${eleve.parent_nom}<br>
                                    <strong>Contact :</strong> ${eleve.parent_contact}
                                </div>
                            </div>
                            ${eleve.date_convocation && eleve.date_convocation !== '-' ? `<div class="mt-2"><strong>Date de convocation :</strong> ${eleve.date_convocation}</div>` : ''}
                        </div>
                    </div>
                    
                    <div class="detail-section">
                        <div class="detail-section-header"><i class="fas fa-balance-scale"></i> Résumé des conseils</div>
                        <div class="detail-section-content">
                            <div class="row">
                                <div class="col-md-4">
                                    <strong>Nombre total de conseils :</strong><br>
                                    <span class="text-primary font-weight-bold">${eleve.nb_conseils} conseil${eleve.nb_conseils > 1 ? 's' : ''}</span>
                                </div>
                                <div class="col-md-4">
                                    <strong>Premier conseil :</strong><br>
                                    <span class="text-muted">${eleve.premier_conseil ? new Date(eleve.premier_conseil).toLocaleDateString('fr-FR') : 'N/A'}</span>
                                </div>
                                <div class="col-md-4">
                                    <strong>Dernier conseil :</strong><br>
                                    <span class="text-warning">${eleve.dernier_conseil ? new Date(eleve.dernier_conseil).toLocaleDateString('fr-FR') : 'N/A'}</span>
                                </div>
                            </div>
                            <div class="mt-3 text-center">
                                <p class="text-info">
                                    <strong><i class="fas fa-clipboard-list"></i> Pour voir les détails complets de chaque conseil, consultez la section "Tous les conseils effectués" ci-dessus.</strong>
                                </p>
                            </div>
                        </div>
                    </div>
                `;
                
                modalBody.innerHTML = html;
            } else {
                modalBody.innerHTML = '<div class="alert alert-danger">Élève non trouvé dans les données chargées.</div>';
            }
        }
        
        // Fonction pour fermer le modal
        function fermerModal() {
            document.getElementById('eleveModal').style.display = 'none';
        }
        
        // Fermer le modal en cliquant en dehors
        window.onclick = function(event) {
            const modal = document.getElementById('eleveModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
        
        // Gestion du formulaire de recherche
        document.addEventListener('DOMContentLoaded', function() {
            const searchForm = document.getElementById('searchForm');
            const searchInput = document.getElementById('search');
            
            // Soumettre uniquement quand le bouton est cliqué ou Enter est pressé
            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    searchForm.submit();
                }
            });
            
            // Améliorer l'expérience utilisateur avec des transitions
            setTimeout(() => {
                const fadeElements = document.querySelectorAll('.fade-in');
                fadeElements.forEach((element, index) => {
                    element.style.animationDelay = `${index * 0.1}s`;
                });
            }, 50);
            
            searchForm.classList.add('fade-in');
            
            setTimeout(() => {
                searchInput.blur();
            }, 300);
            
            searchForm.addEventListener('submit', function() {
                const fadeElements = document.querySelectorAll('.fade-in');
                fadeElements.forEach((element, index) => {
                    element.style.animationDelay = `${index * 0.1}s`;
                });
            });
        });
    </script>
</body>
</html>