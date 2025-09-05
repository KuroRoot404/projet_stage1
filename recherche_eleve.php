<?php
require_once 'includes/db.php';

$message = '';
$messageType = '';
$eleve_selectionne = null;
$historique_conseils = [];

// Traitement de la recherche d'élève
if ($_GET['search_eleve'] ?? '') {
    $search = trim($_GET['search_eleve']);
    
    try {
        $stmt = $pdo->prepare("
            SELECT e.*, a.libelle as annee_libelle,
                   COUNT(DISTINCT ec.conseil_id) as nb_conseils
            FROM eleves e
            JOIN annees_scolaires a ON e.annee_id = a.id
            LEFT JOIN eleve_conseil ec ON e.id = ec.eleve_id
            WHERE e.nom LIKE ? OR e.prenom LIKE ? 
               OR CONCAT(e.nom, ' ', e.prenom) LIKE ?
               OR CONCAT(e.prenom, ' ', e.nom) LIKE ?
            GROUP BY e.id
            ORDER BY e.nom, e.prenom
        ");
        $searchParam = "%$search%";
        $stmt->execute([$searchParam, $searchParam, $searchParam, $searchParam]);
        $eleves_trouves = $stmt->fetchAll();
        
    } catch (PDOException $e) {
        $message = 'Erreur lors de la recherche : ' . $e->getMessage();
        $messageType = 'danger';
        $eleves_trouves = [];
    }
}

// Affichage du dossier complet d'un élève
if ($_GET['eleve_id'] ?? '') {
    $eleve_id = (int)$_GET['eleve_id'];
    
    try {
        // Récupération des infos de l'élève
        $stmt = $pdo->prepare("
            SELECT e.*, a.libelle as annee_libelle
            FROM eleves e
            JOIN annees_scolaires a ON e.annee_id = a.id
            WHERE e.id = ?
        ");
        $stmt->execute([$eleve_id]);
        $eleve_selectionne = $stmt->fetch();
        
        if ($eleve_selectionne) {
            // Récupération de l'historique des conseils
            $stmt = $pdo->prepare("
                SELECT c.*, ec.cas_numero, ec.motif_specifique, ec.piece_justificative, 
                       ec.photo_piece, ec.decision_individuelle, ec.sanctions,
                       COUNT(DISTINCT ec2.eleve_id) as nb_autres_eleves
                FROM conseils c
                JOIN eleve_conseil ec ON c.id = ec.conseil_id
                LEFT JOIN eleve_conseil ec2 ON c.id = ec2.conseil_id AND ec2.eleve_id != ?
                WHERE ec.eleve_id = ?
                GROUP BY c.id, ec.id
                ORDER BY c.date_conseil DESC, ec.cas_numero
            ");
            $stmt->execute([$eleve_id, $eleve_id]);
            $historique_conseils = $stmt->fetchAll();
        }
        
    } catch (PDOException $e) {
        $message = 'Erreur lors de la récupération du dossier : ' . $e->getMessage();
        $messageType = 'danger';
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recherche d'Élèves | Conseils de Discipline</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <header>
        <div class="header-content">
            <div class="site-name">
                <h1><i class="fas fa-user-graduate"></i> Recherche d'élèves</h1>
                <p>Rechercher et consulter les dossiers des élèves</p>
            </div>
            <nav class="nav-links">
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                <a href="dashboard.php"><i class="fas fa-chart-line"></i> Dashboard</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> fade-in">
                <?php echo escape($message); ?>
            </div>
        <?php endif; ?>

        <!-- Formulaire de recherche d'élève -->
        <div class="card fade-in">
            <div class="card-header">
                <h2>🔍 Rechercher un élève</h2>
            </div>
            <div class="card-body">
                <form method="GET" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="search_eleve">Nom ou prénom de l'élève :</label>
                            <input type="text" 
                                   id="search_eleve" 
                                   name="search_eleve" 
                                   class="form-control" 
                                   placeholder="Tapez le nom ou prénom..."
                                   value="<?php echo escape($_GET['search_eleve'] ?? ''); ?>"
                                   required>
                        </div>
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-search"></i> Rechercher
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Résultats de recherche -->
        <?php if (isset($eleves_trouves)): ?>
            <?php if (empty($eleves_trouves)): ?>
                <div class="alert alert-info fade-in">
                    <strong>🔍 Aucun élève trouvé</strong> pour "<?php echo escape($_GET['search_eleve']); ?>"
                </div>
            <?php else: ?>
                <div class="card fade-in">
                    <div class="card-header">
                        <h2>👥 Élèves trouvés (<?php echo count($eleves_trouves); ?>)</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nom - Prénom</th>
                                        <th>Classe</th>
                                        <th>Année scolaire</th>
                                        <th>Parent</th>
                                        <th>Nb conseils</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($eleves_trouves as $eleve): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo escape($eleve['nom'] . ' ' . $eleve['prenom']); ?></strong>
                                            </td>
                                            <td><?php echo escape($eleve['classe']); ?></td>
                                            <td>
                                                <span class="text-primary"><?php echo escape($eleve['annee_libelle']); ?></span>
                                            </td>
                                            <td>
                                                <small>
                                                    <?php echo escape($eleve['parent_nom']); ?><br>
                                                    <span class="text-muted"><?php echo escape($eleve['parent_contact']); ?></span>
                                                </small>
                                            </td>
                                            <td>
                                                <span class="<?php echo $eleve['nb_conseils'] > 0 ? 'text-warning' : 'text-muted'; ?>">
                                                    <?php echo $eleve['nb_conseils']; ?> conseil(s)
                                                </span>
                                            </td>
                                            <td>
                                                <a href="?eleve_id=<?php echo $eleve['id']; ?>" class="btn btn-sm btn-primary">
                                                    📋 Voir dossier
                                                </a>
                                                <a href="dashboard.php?annee_id=<?php echo $eleve['annee_id']; ?>" class="btn btn-sm btn-secondary">
                                                    📊 Dashboard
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
        <?php endif; ?>

        <!-- Dossier complet de l'élève -->
        <?php if ($eleve_selectionne): ?>
            <div class="card fade-in">
                <div class="card-header">
                    <h2>📋 Dossier complet de <?php echo escape($eleve_selectionne['nom'] . ' ' . $eleve_selectionne['prenom']); ?></h2>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-6">
                            <h4>👤 Informations personnelles</h4>
                            <p><strong>Nom complet :</strong> <?php echo escape($eleve_selectionne['nom'] . ' ' . $eleve_selectionne['prenom']); ?></p>
                            <p><strong>Classe :</strong> <?php echo escape($eleve_selectionne['classe']); ?></p>
                            <p><strong>Année scolaire :</strong> <?php echo escape($eleve_selectionne['annee_libelle']); ?></p>
                            
                            <h4 class="mt-3">👨‍👩‍👧‍👦 Informations famille</h4>
                            <p><strong>Parent/Tuteur :</strong> <?php echo escape($eleve_selectionne['parent_nom']); ?></p>
                            <p><strong>Contact :</strong> <?php echo escape($eleve_selectionne['parent_contact']); ?></p>
                            
                            <?php if ($eleve_selectionne['date_convocation']): ?>
                                <p><strong>Date de convocation :</strong> 
                                <span class="text-warning">📅 <?php echo formatDate($eleve_selectionne['date_convocation']); ?></span></p>
                            <?php endif; ?>
                        </div>
                        <div class="col-6">
                            <div class="stats-grid">
                                <div class="stat-card">
                                    <span class="stat-number"><?php echo count($historique_conseils); ?></span>
                                    <span class="stat-label">⚖️ Total conseils</span>
                                </div>
                                <div class="stat-card">
                                    <span class="stat-number">
                                        <?php 
                                        $nb_cas = array_sum(array_column($historique_conseils, 'cas_numero'));
                                        echo $nb_cas;
                                        ?>
                                    </span>
                                    <span class="stat-label">📋 Cas traités</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Historique des conseils -->
            <?php if (!empty($historique_conseils)): ?>
                <div class="card fade-in">
                    <div class="card-header">
                        <h2>⚖️ Historique disciplinaire</h2>
                    </div>
                    <div class="card-body">
                        <?php foreach ($historique_conseils as $conseil): ?>
                            <div class="conseil-history-card" style="border: 1px solid #dee2e6; border-radius: 8px; padding: 1.5rem; margin-bottom: 2rem; background: #fafafa;">
                                <div class="row">
                                    <div class="col-3">
                                        <h5>📅 <?php echo formatDate($conseil['date_conseil']); ?></h5>
                                        <p><small class="text-muted">Année <?php echo escape($eleve_selectionne['annee_libelle']); ?></small></p>
                                        <p><strong>Cas n°<?php echo $conseil['cas_numero']; ?></strong></p>
                                        <?php if ($conseil['nb_autres_eleves'] > 0): ?>
                                            <p><small class="text-info">+ <?php echo $conseil['nb_autres_eleves']; ?> autre(s) élève(s)</small></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-4">
                                        <h6>📋 Motif spécifique :</h6>
                                        <?php if ($conseil['motif_specifique']): ?>
                                            <div style="background: white; padding: 0.75rem; border-radius: 4px; border-left: 4px solid #e74c3c;">
                                                <?php echo nl2br(escape($conseil['motif_specifique'])); ?>
                                            </div>
                                        <?php else: ?>
                                            <p class="text-muted"><em>Non renseigné</em></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-3">
                                        <h6>⚖️ Décision individuelle :</h6>
                                        <?php if ($conseil['decision_individuelle']): ?>
                                            <div style="background: white; padding: 0.75rem; border-radius: 4px; border-left: 4px solid #3498db;">
                                                <?php echo nl2br(escape($conseil['decision_individuelle'])); ?>
                                            </div>
                                        <?php else: ?>
                                            <p class="text-muted"><em>Non renseignée</em></p>
                                        <?php endif; ?>
                                        
                                        <?php if ($conseil['sanctions']): ?>
                                            <h6 class="mt-2">⚠️ Sanctions :</h6>
                                            <div style="background: #fff3cd; padding: 0.5rem; border-radius: 4px; font-size: 0.9rem;">
                                                <?php echo nl2br(escape($conseil['sanctions'])); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-2">
                                        <h6>📎 Pièces :</h6>
                                        <?php if ($conseil['piece_justificative'] && fileExists($conseil['piece_justificative'])): ?>
                                            <a href="assets/uploads/<?php echo escape($conseil['piece_justificative']); ?>" 
                                               target="_blank" class="btn btn-sm btn-success mb-1">
                                                📄 Document
                                            </a><br>
                                        <?php endif; ?>
                                        
                                        <?php if ($conseil['photo_piece'] && fileExists($conseil['photo_piece'])): ?>
                                            <a href="assets/uploads/<?php echo escape($conseil['photo_piece']); ?>" 
                                               target="_blank" class="btn btn-sm btn-info">
                                                📸 Photo
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php if (!$conseil['piece_justificative'] && !$conseil['photo_piece']): ?>
                                            <p class="text-muted"><em>Aucune pièce</em></p>
                                        <?php endif; ?>
                                        
                                        <div class="mt-2">
                                            <a href="voir_conseil.php?id=<?php echo $conseil['id']; ?>" class="btn btn-sm btn-primary">
                                                👁️ Détails
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-success fade-in">
                    <strong>✅ Aucun antécédent disciplinaire</strong> pour cet élève.
                </div>
            <?php endif; ?>

            <!-- Actions -->
            <div class="text-center mb-4">
                <a href="?search_eleve=<?php echo urlencode($_GET['search_eleve'] ?? ''); ?>" class="btn btn-secondary">
                    ← Retour à la recherche
                </a>
                <button onclick="window.print()" class="btn btn-primary" style="margin-left: 1rem;">
                    🖨️ Imprimer le dossier
                </button>
            </div>
        <?php endif; ?>

    </div>

    <script>
        // Animation au chargement
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.fade-in');
            cards.forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
            });

            // Focus sur le champ de recherche
            const searchInput = document.getElementById('search_eleve');
            if (searchInput && !searchInput.value) {
                searchInput.focus();
            }
        });

        // Styles d'impression
        const printStyles = `
            @media print {
                header, .nav-links, .btn { display: none !important; }
                .container { margin: 0; padding: 0; max-width: 100%; }
                .card { box-shadow: none; border: 1px solid #ddd; margin-bottom: 1rem; }
                body { font-size: 12px; }
                .conseil-history-card { break-inside: avoid; }
            }
        `;
        const style = document.createElement('style');
        style.textContent = printStyles;
        document.head.appendChild(style);
    </script>
</body>
</html>