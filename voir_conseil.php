<?php
require_once 'includes/db.php';

$conseil_id = (int)($_GET['id'] ?? 0);

// Récupération des informations du conseil
try {
    $stmt = $pdo->prepare("
        SELECT c.*, a.libelle as annee_libelle
        FROM conseils c
        JOIN annees_scolaires a ON c.annee_id = a.id
        WHERE c.id = ?
    ");
    $stmt->execute([$conseil_id]);
    $conseil = $stmt->fetch();
    
    if (!$conseil) {
        header('Location: index.php');
        exit;
    }
} catch (PDOException $e) {
    header('Location: index.php');
    exit;
}

// Récupération des élèves concernés
try {
    $stmt = $pdo->prepare("
        SELECT e.*, ec.motif, ec.piece_justificative
        FROM eleves e
        JOIN eleve_conseil ec ON e.id = ec.eleve_id
        WHERE ec.conseil_id = ?
        ORDER BY e.nom, e.prenom
    ");
    $stmt->execute([$conseil_id]);
    $eleves_concernes = $stmt->fetchAll();
} catch (PDOException $e) {
    $eleves_concernes = [];
}

// Récupération des professeurs présents
try {
    $stmt = $pdo->prepare("
        SELECT p.*
        FROM professeurs p
        JOIN prof_conseil pc ON p.id = pc.professeur_id
        WHERE pc.conseil_id = ?
        ORDER BY p.nom, p.prenom
    ");
    $stmt->execute([$conseil_id]);
    $membres_presents = $stmt->fetchAll();  // Renommé de professeurs_presents
} catch (PDOException $e) {
    $membres_presents = [];  // Renommé
}

// Fonction pour vérifier l'existence d'un fichier
function fileExists($filename) {
    if (!$filename) return false;
    return file_exists(__DIR__ . '/assets/uploads/' . $filename);
}

// Fonction pour formater les dates en français
function formatDateFr($date, $format = 'd/m/Y') {
    if (!$date) return 'N/A';
    
    setlocale(LC_TIME, 'fr_FR.UTF-8', 'fr_FR', 'fr');
    
    $timestamp = strtotime($date);
    
    switch ($format) {
        case 'full':
            return strftime('%A %d %B %Y', $timestamp);
        case 'datetime':
            return strftime('%d/%m/%Y à %H:%M', $timestamp);
        default:
            return strftime('%d/%m/%Y', $timestamp);
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Conseil du <?php echo formatDate($conseil['date_conseil']); ?> - <?php echo escape($conseil['annee_libelle']); ?></title>
    <link rel="icon" type="image/png" href="assets/images/CJ.png"> <!-- Ajout du logo -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <header>
        <div class="header-content">
            <div class="logo">
                <h1><i class="fas fa-book"></i> Conseils de Discipline</h1>
                <p>Détails du Conseil - <?php echo escape($conseil['annee_libelle']); ?></p>
            </div>
            <nav class="nav-links">
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                <a href="dashboard.php?annee_id=<?php echo $conseil['annee_id']; ?>"><i class="fas fa-chart-bar"></i> Dashboard</a>
                <a href="recherche.php" class="btn btn-secondary btn-sm"><i class="fas fa-search"></i> Rechercher</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <!-- Informations générales -->
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-balance-scale"></i> Conseil de discipline du <?php echo formatDateFr($conseil['date_conseil']); ?></h2>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-6">
                        <p><strong><i class="fas fa-calendar-alt"></i> Date du conseil :</strong><br>
                        <?php echo formatDateFr($conseil['date_conseil'], 'full'); ?></p>
                        
                        <p><strong><i class="fas fa-graduation-cap"></i> Année Academique :</strong><br>
                        <?php echo escape($conseil['annee_libelle']); ?></p>
                        
                        <p><strong><i class="fas fa-clock"></i> Créé le :</strong><br>
                        <?php echo formatDateFr($conseil['date_creation'], 'datetime'); ?></p>
                    </div>
                    <div class="col-6">
                        <div class="stats-grid">
                            <div class="stat-card">
                                <span class="stat-number"><?php echo count($eleves_concernes); ?></span>
                                <span class="stat-label"><i class="fas fa-users"></i> Élèves concernés</span>
                            </div>
                            <div class="stat-card">
                                <span class="stat-number"><?php echo count($membres_presents); ?></span>
                                <span class="stat-label"><i class="fas fa-user-tie"></i> Membres présents</span>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($conseil['recommandations']): ?>
                    <div style="margin-top: 2rem; padding: 1rem; background: #f8f9fa; border-radius: 8px;">
                        <h4><i class="fas fa-lightbulb"></i> Recommandations générales :</h4>
                        <p style="margin-bottom: 0; white-space: pre-wrap;"><?php echo escape($conseil['recommandations']); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Fichiers du conseil -->
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-paperclip"></i> Documents du conseil</h2>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-4">
                        <div class="text-center" style="padding: 1rem; border: 2px dashed #dee2e6; border-radius: 8px;">
                            <?php if ($conseil['convocation'] && fileExists($conseil['convocation'])): ?>
                                <a href="assets/uploads/<?php echo escape($conseil['convocation']); ?>" 
                                   target="_blank" class="btn btn-primary">
                                    <i class="fas fa-file-alt"></i> Voir la Convocation
                                </a>
                            <?php else: ?>
                                <p class="text-muted"><i class="fas fa-file-alt"></i> Convocation<br><small>Non disponible</small></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="text-center" style="padding: 1rem; border: 2px dashed #dee2e6; border-radius: 8px;">
                            <?php if ($conseil['pv'] && fileExists($conseil['pv'])): ?>
                                <a href="assets/uploads/<?php echo escape($conseil['pv']); ?>" 
                                   target="_blank" class="btn btn-primary">
                                    <i class="fas fa-file-signature"></i> Voir le PV
                                </a>
                            <?php else: ?>
                                <p class="text-muted"><i class="fas fa-file-signature"></i> Procès-verbal<br><small>Non disponible</small></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="text-center" style="padding: 1rem; border: 2px dashed #dee2e6; border-radius: 8px;">
                            <?php if ($conseil['decision'] && fileExists($conseil['decision'])): ?>
                                <a href="assets/uploads/<?php echo escape($conseil['decision']); ?>" 
                                   target="_blank" class="btn btn-primary">
                                    <i class="fas fa-gavel"></i> Voir la Décision
                                </a>
                            <?php else: ?>
                                <p class="text-muted"><i class="fas fa-gavel"></i> Décision<br><small>Non disponible</small></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Élèves concernés -->
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-users"></i> Élèves concernés (<?php echo count($eleves_concernes); ?>)</h2>
            </div>
            <div class="card-body">
                <?php if (empty($eleves_concernes)): ?>
                    <p class="text-muted text-center">Aucun élève associé à ce conseil.</p>
                <?php else: ?>
                    <?php foreach ($eleves_concernes as $eleve): ?>
                        <div class="student-detail-card" style="border: 1px solid #dee2e6; border-radius: 8px; padding: 1.5rem; margin-bottom: 1.5rem; background: #fafafa;">
                            <div class="row">
                                <div class="col-4">
                                    <h4><?php echo escape($eleve['nom'] . ' ' . $eleve['prenom']); ?></h4>
                                    <p><strong>Classe :</strong> <?php echo escape($eleve['classe']); ?></p>
                                    <p><strong>Parent/Tuteur :</strong><br>
                                       <?php echo escape($eleve['parent_nom']); ?><br>
                                       <small class="text-muted"><?php echo escape($eleve['parent_contact']); ?></small>
                                    </p>
                                    <?php if ($eleve['date_convocation']): ?>
                                        <p><strong>Date de convocation :</strong><br>
                                        <span class="text-warning"><i class="fas fa-calendar-alt"></i> <?php echo formatDateFr($eleve['date_convocation']); ?></span></p>
                                    <?php endif; ?>
                                </div>
                                <div class="col-5">
                                    <h5><i class="fas fa-clipboard"></i> Motif spécifique :</h5>
                                    <?php if ($eleve['motif']): ?>
                                        <div style="background: white; padding: 1rem; border-radius: 4px; border-left: 4px solid #3498db;">
                                            <?php echo nl2br(escape($eleve['motif'])); ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-muted"><em>Aucun motif spécifique renseigné</em></p>
                                    <?php endif; ?>
                                </div>
                                <div class="col-3">
                                    <h5><i class="fas fa-paperclip"></i> Pièce justificative :</h5>
                                    <?php if ($eleve['piece_justificative'] && fileExists($eleve['piece_justificative'])): ?>
                                        <a href="assets/uploads/<?php echo escape($eleve['piece_justificative']); ?>" 
                                           target="_blank" class="btn btn-success btn-sm">
                                            <i class="fas fa-file-alt"></i> Voir le document
                                        </a>
                                        <br><small class="text-muted"><?php echo escape($eleve['piece_justificative']); ?></small>
                                    <?php else: ?>
                                        <p class="text-muted"><em>Aucune pièce jointe</em></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Professeurs présents -->
        <?php if (!empty($membres_presents)): ?>
        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-user-tie"></i> Membres présents (<?php echo count($membres_presents); ?>)</h2>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($membres_presents as $membre): ?>
                        <div class="col-4">
                            <div class="text-center" style="padding: 1rem; border: 1px solid #dee2e6; border-radius: 8px; margin-bottom: 1rem; background: #f8f9fa;">
                                <h5><?php echo escape($membre['nom'] . ' ' . $membre['prenom']); ?></h5>
                                <p class="text-primary"><?php echo escape($membre['matiere']); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Actions -->
        <div class="text-center mb-4">
            <a href="dashboard.php?annee_id=<?php echo $conseil['annee_id']; ?>" class="btn btn-secondary btn-lg">
                ← Retour au dashboard
            </a>
            <button onclick="window.print()" class="btn btn-primary btn-lg" style="margin-left: 1rem;">
                <i class="fas fa-print"></i> Imprimer
            </button>
        </div>
    </div>

    <script>
        // Animation au chargement
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.fade-in');
            cards.forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
            });
        });

        // Styles d'impression
        const printStyles = `
            @media print {
                header, .nav-links, .btn { display: none !important; }
                .container { margin: 0; padding: 0; max-width: 100%; }
                .card { box-shadow: none; border: 1px solid #ddd; margin-bottom: 1rem; }
                body { font-size: 12px; }
                .student-detail-card { break-inside: avoid; }
            }
        `;
        const style = document.createElement('style');
        style.textContent = printStyles;
        document.head.appendChild(style);
    </script>
</body>
</html>