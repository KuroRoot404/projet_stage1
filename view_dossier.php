<?php include('includes/db.php'); ?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rechercher un dossier</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <h1>🔍 Rechercher un conseil de discipline</h1>

    <form method="GET">
        <label>Année scolaire :</label>
        <input type="number" name="annee">

        <label>Date exacte :</label>
        <input type="date" name="date_conseil">

        <label>Nom ou prénom d’élève :</label>
        <input type="text" name="eleve">

        <input type="submit" value="Rechercher">
    </form>

    <hr>

    <?php
    // Base de la requête
    $query = "SELECT * FROM conseils WHERE 1=1";
    $params = [];

    // Filtres
    if (!empty($_GET['annee'])) {
        $query .= " AND annee = ?";
        $params[] = $_GET['annee'];
    }

    if (!empty($_GET['date_conseil'])) {
        $query .= " AND date_conseil = ?";
        $params[] = $_GET['date_conseil'];
    }

    $conseils = $pdo->prepare($query);
    $conseils->execute($params);
    $resultats = $conseils->fetchAll();

    // Filtrage par élève (en extra, après la requête principale)
    if (!empty($_GET['eleve'])) {
        $eleveQuery = $_GET['eleve'];
        $filtreParNom = true;
    } else {
        $filtreParNom = false;
    }

    if (count($resultats) == 0) {
        echo "<p>❌ Aucun conseil trouvé.</p>";
    }

    foreach ($resultats as $c) {
        // Si on filtre par élève, vérifier si l’élève appartient à ce conseil
        if ($filtreParNom) {
            $stmt = $pdo->prepare("
                SELECT e.* FROM eleves e
                JOIN eleve_conseil ec ON ec.eleve_id = e.id
                WHERE ec.conseil_id = ? AND (e.nom LIKE ? OR e.prenom LIKE ?)
            ");
            $stmt->execute([$c['id'], "%$eleveQuery%", "%$eleveQuery%"]);
            $elevesFiltres = $stmt->fetchAll();

            if (count($elevesFiltres) == 0) continue;
        }

        echo "<div style='border:1px solid #ccc; padding:10px; margin:10px 0'>";
        echo "<h2>📁 Conseil du " . $c['date_conseil'] . " (Année : " . $c['annee'] . ")</h2>";
        echo "<p><strong>Recommandations :</strong> " . $c['recommandations'] . "</p>";

        echo "<p><a href='{$c['convocation']}' target='_blank'>📎 Convocation</a></p>";
        echo "<p><a href='{$c['pv']}' target='_blank'>📄 PV</a></p>";
        echo "<p><a href='{$c['decision']}' target='_blank'>✅ Décision</a></p>";

        // Élèves concernés
        $stmt = $pdo->prepare("
            SELECT e.*, ec.piece_justificative 
            FROM eleves e
            JOIN eleve_conseil ec ON e.id = ec.eleve_id
            WHERE ec.conseil_id = ?
        ");
        $stmt->execute([$c['id']]);
        $eleves = $stmt->fetchAll();

        echo "<h4>👨‍🎓 Élèves concernés :</h4><ul>";
        foreach ($eleves as $e) {
            echo "<li>{$e['nom']} {$e['prenom']} ({$e['classe']})";
            if (!empty($e['piece_justificative'])) {
                echo " — <a href='{$e['piece_justificative']}' target='_blank'>📎 Pièce justificative</a>";
            }
            echo "</li>";
        }
        echo "</ul>";

        echo "</div>";
    }
    ?>
</body>
</html>
