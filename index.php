<?php
require_once 'includes/db.php';

$message = '';
$messageType = '';

// Traitement de la création d'une nouvelle année scolaire
if ($_POST['action'] ?? '' === 'create_year') {
    $libelle = trim($_POST['libelle'] ?? '');
    
    if (empty($libelle)) {
        $message = 'Le libellé de l\'année scolaire est requis.';
        $messageType = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO annees_scolaires (libelle) VALUES (?)");
            $stmt->execute([$libelle]);
            $message = "Année scolaire \"$libelle\" créée avec succès !";
            $messageType = 'success';
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $message = 'Cette année scolaire existe déjà.';
                $messageType = 'warning';
            } else {
                $message = 'Erreur lors de la création : ' . $e->getMessage();
                $messageType = 'danger';
            }
        }
    }
}

// Récupération des années scolaires pour la recherche
$searchTerm = $_GET['search'] ?? '';
$whereClause = '';
$params = [];

if (!empty($searchTerm)) {
    $whereClause = 'WHERE libelle LIKE ?';
    $params[] = "%$searchTerm%";
}

try {
    $stmt = $pdo->prepare("
        SELECT a.*, 
               COUNT(DISTINCT e.id) as nb_eleves,
               COUNT(DISTINCT p.id) as nb_professeurs,
               COUNT(DISTINCT c.id) as nb_conseils
        FROM annees_scolaires a
        LEFT JOIN eleves e ON a.id = e.annee_id
        LEFT JOIN professeurs p ON a.id = p.annee_id
        LEFT JOIN conseils c ON a.id = c.annee_id
        $whereClause
        GROUP BY a.id
        ORDER BY a.libelle DESC
    ");
    $stmt->execute($params);
    $annees = $stmt->fetchAll();
} catch (PDOException $e) {
    $message = 'Erreur lors de la récupération des données : ' . $e->getMessage();
    $messageType = 'danger';
    $annees = [];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Conseils de Discipline</title>
    <link rel="icon" type="image/png" href="/assets/images/CJ.png">
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

    <style>
        /* Header global - Style similaire à dashboard.php */
        header {
            background: linear-gradient(135deg, #1a3b5c 0%, #2c5aa0 100%);
            padding: 1rem 2rem;
            color: white;
            position: relative;
        }

        /* Conteneur principal du header */
        .header-content {
            display: flex;
            justify-content: space-between;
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
            color: white;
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
            border: 2px solid #c8aa6e;
        }

        /* Titre à droite */
        .site-name {
            text-align: right;
        }

        .site-name h1 {
            margin: 0;
            font-size: 1.5rem;
            color: white;
        }

        .site-name p {
            margin: 0;
            font-size: 1rem;
            opacity: 0.9;
            color: #c8aa6e;
        }

        @media (max-width: 768px) {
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

        /* Styles personnalisés pour le nouveau layout */
        .search-section {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .years-available-section {
            margin-top: 2rem;
        }
        
        .years-available-title {
            text-align: center;
            color: #2c3e50;
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <header>
        <div class="header-content">
            <!-- Boutons à gauche -->
            <nav class="nav-links">
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                <a href="#" onclick="document.getElementById('createYearForm').scrollIntoView(); return false;"><i class="fas fa-plus"></i> Créer une année</a>
            </nav>

            <!-- Logo centré -->
            <div class="logo-center">
                <img src="assets/images/CJ.png" alt="Logo">
            </div>

            <!-- Titre à droite -->
            <div class="site-name">
                <h1><i class="fas fa-book"></i> Conseils de Discipline</h1>
                <p>Système de gestion pour établissements scolaires</p>
            </div>
        </div>
    </header>

    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> fade-in">
                <?php echo escape($message); ?>
            </div>
        <?php endif; ?>

        <!-- Recherche des années scolaires - Centrée -->
        <div class="search-section">
            <div class="card fade-in">
                <div class="card-header">
                    <h2><i class="fas fa-search"></i> Rechercher une année Academique</h2>
                </div>
                <div class="card-body">
                    <div class="search-container">
                        <span class="search-icon"><i class="fas fa-search"></i></span>
                        <input type="text" 
                               id="searchInput" 
                               class="search-input" 
                               placeholder="Tapez pour rechercher une année Academique..."
                               value="<?php echo escape($searchTerm); ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des années scolaires - Bien centrée après la recherche -->
        <div class="years-available-section">
            <?php if (empty($annees)): ?>
                <div class="card fade-in">
                    <div class="card-body text-center">
                        <h3 class="text-muted">
                            <?php echo empty($searchTerm) ? '<i class="fas fa-clipboard-list"></i> Aucune année scolaire créée' : '<i class="fas fa-search"></i> Aucun résultat trouvé'; ?>
                        </h3>
                        <p class="text-muted">
                            <?php echo empty($searchTerm) ? 'Commencez par créer votre première année scolaire.' : 'Essayez avec d\'autres termes de recherche.'; ?>
                        </p>
                    </div>
                </div>
            <?php else: ?>
                <h2 class="years-available-title"><i class="fas fa-folder"></i> Années scolaires disponibles (<?php echo count($annees); ?>)</h2>
                <div class="card fade-in">
                    <div class="card-body">
                        <div class="year-grid">
                            <?php foreach ($annees as $annee): ?>
                                <a href="dashboard.php?annee_id=<?php echo $annee['id']; ?>" class="year-card">
                                    <h3><?php echo escape($annee['libelle']); ?></h3>
                                    <div class="year-meta">
                                        <div class="stats-grid">
                                            <div class="stat-item">
                                                <span class="stat-number"><?php echo $annee['nb_eleves']; ?></span>
                                                <span class="stat-label"><i class="fas fa-users"></i> Élèves</span>
                                            </div>
                                            <div class="stat-item">
                                                <span class="stat-number"><?php echo $annee['nb_professeurs']; ?></span>
                                                <span class="stat-label"><i class="fas fa-chalkboard-teacher"></i> Professeurs</span>
                                            </div>
                                            <div class="stat-item">
                                                <span class="stat-number"><?php echo $annee['nb_conseils']; ?></span>
                                                <span class="stat-label"><i class="fas fa-balance-scale"></i> Conseils</span>
                                            </div>
                                        </div>
                                        <small class="text-muted">
                                            Créée le <?php echo formatDate($annee['date_creation'], 'd/m/Y à H:i'); ?>
                                        </small>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Création d'une nouvelle année scolaire - En bas de page -->
        <div class="card fade-in" id="createYearForm" style="margin-top: 3rem;">
            <div class="card-header">
                <h2><i class="fas fa-plus"></i> Créer une nouvelle année Academique</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="create_year">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="libelle">Libellé de l'année Academique :</label>
                            <input type="text" 
                                   id="libelle" 
                                   name="libelle" 
                                   class="form-control" 
                                   placeholder="Ex: 2024-2025" 
                                   pattern="[0-9]{4}-[0-9]{4}"
                                   title="Format attendu : AAAA-AAAA"
                                   required>
                        </div>
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-sparkles"></i> Créer l'année Academique
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <footer>
        <div class="footer-content">
            <p>&copy; <?php echo date('Y'); ?> Conseil de Discipline. Tous droits réservés.</p>
        </div>
    </footer>
    
    <script>
        // Recherche dynamique côté client avec délai
        let searchTimeout;
        document.getElementById('searchInput').addEventListener('input', function() {
            const value = this.value.trim();
            
            // Annuler le timeout précédent
            clearTimeout(searchTimeout);
            
            // Créer un nouveau timeout
            searchTimeout = setTimeout(function() {
                const url = new URL(window.location.href);
                if (value) {
                    url.searchParams.set('search', value);
                } else {
                    url.searchParams.delete('search');
                }
                window.location.href = url.toString();
            }, 1000); // Attendre 1 seconde après la dernière frappe
        });
    </script>
</body>
</html>