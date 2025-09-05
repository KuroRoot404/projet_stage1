<?php include('includes/db.php'); ?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liste des membres | Conseils de Discipline</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <header>
        <div class="header-content">
            <div class="site-name">
                <h1><i class="fas fa-users"></i> Liste des membres</h1>
                <p>Gestion des membres du conseil</p>
            </div>
            <nav class="nav-links">
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                <a href="dashboard.php"><i class="fas fa-chart-line"></i> Dashboard</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <table border="1" cellpadding="8">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nom</th>
                    <th>Prénom</th>
                    <th>Fonction</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $stmt = $pdo->query("SELECT * FROM membres ORDER BY nom");
                foreach ($stmt as $membre) {
                    echo "<tr>
                            <td>{$membre['id']}</td>
                            <td>{$membre['nom']}</td>
                            <td>{$membre['prenom']}</td>
                            <td>{$membre['fonction']}</td>
                          </tr>";
                }
                ?>
            </tbody>
        </table>
    </div>
</body>
</html>
