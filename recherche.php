<?php
require_once 'includes/db.php';

$message = '';
$messageType = '';
$resultats = [];

// Traitement de la recherche - vérifier si au moins un paramètre de recherche est présent
$search = trim($_GET['search'] ?? '');
$date_debut = $_GET['date_debut'] ?? '';
$date_fin = $_GET['date_fin'] ?? '';
$annee_id = (int)($_GET['annee_id'] ?? 0);

$hasSearchCriteria = !empty($search) || !empty($date_debut) || !empty($date_fin) || $annee_id > 0;

if ($hasSearchCriteria) {
    // Construction de la requête
    $whereConditions = [];
    $params = [];
    
    // Recherche textuelle
    if (!empty($search)) {
        $whereConditions[] = "(
            e.nom LIKE ? OR e.prenom LIKE ? OR 
            c.motif_general LIKE ? OR
            c.recommandations LIKE ? OR 
            ec.motif LIKE ?
        )";
        $searchParam = "%$search%";
        $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
    }
    
    // Filtre par date
    if (!empty($date_debut)) {
        $whereConditions[] = "c.date_conseil >= ?";
        $params[] = $date_debut;
    }
    
    if (!empty($date_fin)) {
        $whereConditions[] = "c.date_conseil <= ?";
        $params[] = $date_fin;
    }
    
    // Filtre par année scolaire
    if ($annee_id > 0) {
        $whereConditions[] = "c.annee_id = ?";
        $params[] = $annee_id;
    }
    
    $whereClause = '';
    if (!empty($whereConditions)) {
        $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
    }
    
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT c.*, a.libelle as annee_libelle,
                   COUNT(DISTINCT ec.eleve_id) as nb_eleves,
                   COUNT(DISTINCT pc.professeur_id) as nb_professeurs,
                   GROUP_CONCAT(DISTINCT CONCAT(e.nom, ' ', e.prenom) SEPARATOR ', ') as eleves_noms
            FROM conseils c
            JOIN annees_scolaires a ON c.annee_id = a.id
            LEFT JOIN eleve_conseil ec ON c.id = ec.conseil_id
            LEFT JOIN eleves e ON ec.eleve_id = e.id
            LEFT JOIN prof_conseil pc ON c.id = pc.conseil_id
            $whereClause
            GROUP BY c.id
            ORDER BY c.date_conseil DESC
        ");
        
        $stmt->execute($params);
        $resultats = $stmt->fetchAll();
        
        if (empty($resultats)) {
            $message = 'Aucun résultat trouvé pour votre recherche.';
            $messageType = 'info';
        }
        
    } catch (PDOException $e) {
        $message = 'Erreur lors de la recherche : ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// Récupération des années scolaires pour le filtre
try {
    $stmt = $pdo->prepare("SELECT * FROM annees_scolaires ORDER BY libelle DESC");
    $stmt->execute();
    $annees = $stmt->fetchAll();
} catch (PDOException $e) {
    $annees = [];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recherche de Conseils | Conseils de Discipline</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header>
        <div class="header-content">
            <div class="logo">
                <h1>📚 Conseils de Discipline</h1>
                <p>Recherche et filtrage des conseils</p>
            </div>
            <nav class="nav-links">
                <a href="index.php">🏠 Accueil</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> fade-in">
                <?php echo escape($message); ?>
            </div>
        <?php endif; ?>

        <!-- Formulaire de recherche -->
        <div class="card fade-in">
            <div class="card-header">
                <h2>🔍 Rechercher des conseils de discipline</h2>
            </div>
            <div class="card-body">
                <form method="GET" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="search">Recherche textuelle :</label>
                            <input type="text" 
                                   id="search" 
                                   name="search" 
                                   class="form-control" 
                                   placeholder="Nom d'élève, motif, recommandations..."
                                   value="<?php echo escape($search); ?>">
                            <small class="form-text text-muted">
                                Recherche dans les noms d'élèves, motifs et recommandations
                            </small>
                        </div>
                        <div class="form-group">
                            <label for="annee_id">Année scolaire :</label>
                            <select id="annee_id" name="annee_id" class="form-control">
                                <option value="">Toutes les années</option>
                                <?php foreach ($annees as $annee): ?>
                                    <option value="<?php echo $annee['id']; ?>" 
                                            <?php echo $annee_id == $annee['id'] ? 'selected' : ''; ?>>
                                        <?php echo escape($annee['libelle']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="date_debut">Date de début :</label>
                            <input type="date" 
                                   id="date_debut" 
                                   name="date_debut" 
                                   class="form-control"
                                   value="<?php echo escape($date_debut); ?>">
                        </div>
                        <div class="form-group">
                            <label for="date_fin">Date de fin :</label>
                            <input type="date" 
                                   id="date_fin" 
                                   name="date_fin" 
                                   class="form-control"
                                   value="<?php echo escape($date_fin); ?>">
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" class="btn btn-primary btn-lg">
                            🔍 Rechercher
                        </button>
                        <a href="recherche.php" class="btn btn-secondary btn-lg" style="margin-left: 10px;">
                            🔄 Réinitialiser
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Message d'information si pas de recherche -->
        <?php if (!$hasSearchCriteria): ?>
            <div class="card fade-in">
                <div class="card-body text-center">
                    <h3>🔍 Effectuez une recherche</h3>
                    <p class="text-muted">
                        Utilisez le formulaire ci-dessus pour rechercher des conseils de discipline selon vos critères.
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Résultats de la recherche -->
        <?php if (!empty($resultats)): ?>
            <div class="card fade-in">
                <div class="card-header">
                    <h2>📋 Résultats de la recherche</h2>
                    <p class="text-muted mb-0">
                        <?php echo count($resultats); ?> conseil(s) trouvé(s)
                    </p>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Année scolaire</th>
                                    <th>Nb élèves</th>
                                    <th>Élèves concernés</th>
                                    <th>Nb professeurs</th>
                                    <th>Motif général</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($resultats as $conseil): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo date('d/m/Y', strtotime($conseil['date_conseil'])); ?></strong>
                                        </td>
                                        <td>
                                            <span class="badge badge-primary">
                                                <?php echo escape($conseil['annee_libelle']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge badge-info">
                                                <?php echo $conseil['nb_eleves']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            $eleves = $conseil['eleves_noms'];
                                            if (strlen($eleves) > 50) {
                                                echo escape(substr($eleves, 0, 50)) . '...';
                                            } else {
                                                echo escape($eleves);
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-success">
                                                <?php echo $conseil['nb_professeurs']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            $motif = $conseil['motif_general'];
                                            if (strlen($motif) > 80) {
                                                echo escape(substr($motif, 0, 80)) . '...';
                                            } else {
                                                echo escape($motif);
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <a href="conseil_detail.php?id=<?php echo $conseil['id']; ?>" 
                                               class="btn btn-info btn-sm">
                                                👁️ Détails
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Statistiques rapides si il y a des résultats -->
        <?php if (!empty($resultats)): ?>
            <div class="row">
                <div class="col-md-4">
                    <div class="stat-card fade-in">
                        <div class="stat-icon">📊</div>
                        <div class="stat-content">
                            <div class="stat-number"><?php echo count($resultats); ?></div>
                            <div class="stat-label">Conseils trouvés</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card fade-in">
                        <div class="stat-icon">👥</div>
                        <div class="stat-content">
                            <div class="stat-number">
                                <?php echo array_sum(array_column($resultats, 'nb_eleves')); ?>
                            </div>
                            <div class="stat-label">Élèves concernés</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card fade-in">
                        <div class="stat-icon">👨‍🏫</div>
                        <div class="stat-content">
                            <div class="stat-number">
                                <?php echo array_sum(array_column($resultats, 'nb_professeurs')); ?>
                            </div>
                            <div class="stat-label">Professeurs impliqués</div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <footer>
        <div class="footer-content">
            <p>&copy; <?php echo date('Y'); ?> Conseil de Discipline. Tous droits réservés.</p>
        </div>
    </footer>

    <script>
        // Animation au chargement
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.fade-in');
            cards.forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
            });
        });

        // Validation des dates
        document.getElementById('date_debut').addEventListener('change', function() {
            const dateDebut = this.value;
            const dateFin = document.getElementById('date_fin').value;
            
            if (dateDebut && dateFin && dateDebut > dateFin) {
                alert('La date de début ne peut pas être postérieure à la date de fin.');
                this.value = '';
            }
        });

        document.getElementById('date_fin').addEventListener('change', function() {
            const dateDebut = document.getElementById('date_debut').value;
            const dateFin = this.value;
            
            if (dateDebut && dateFin && dateDebut > dateFin) {
                alert('La date de fin ne peut pas être antérieure à la date de début.');
                this.value = '';
            }
        });
    </script>

    <style>
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 1.5rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            margin-bottom: 1rem;
        }

        .stat-icon {
            font-size: 2rem;
            margin-right: 1rem;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #2c3e50;
        }

        .stat-label {
            color: #7f8c8d;
            font-size: 0.9rem;
        }

        .badge {
            display: inline-block;
            padding: 0.25em 0.6em;
            font-size: 75%;
            font-weight: 700;
            line-height: 1;
            text-align: center;
            white-space: nowrap;
            vertical-align: baseline;
            border-radius: 0.375rem;
        }

        .badge-primary {
            color: #fff;
            background-color: #007bff;
        }

        .badge-info {
            color: #fff;
            background-color: #17a2b8;
        }

        .badge-success {
            color: #fff;
            background-color: #28a745;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .form-text {
            display: block;
            margin-top: 0.25rem;
            font-size: 0.875em;
        }

        .text-muted {
            color: #6c757d !important;
        }
    </style>
</body>
</html>