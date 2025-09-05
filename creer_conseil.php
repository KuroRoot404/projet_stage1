<?php
require_once 'includes/db.php';

$annee_id = (int)($_GET['annee_id'] ?? 0);
$message = '';
$messageType = '';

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
if ($_POST['action'] ?? '' === 'add_student') {
    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $classe = trim($_POST['classe'] ?? '');
    $parent_nom = trim($_POST['parent_nom'] ?? '');
    $parent_contact = trim($_POST['parent_contact'] ?? '');
    $date_convocation = $_POST['date_convocation'] ?? '';
    
    if (empty($nom) || empty($prenom) || empty($classe) || empty($parent_nom) || empty($parent_contact)) {
        $message = 'Tous les champs sont requis pour ajouter un élève.';
        $messageType = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO eleves (nom, prenom, classe, parent_nom, parent_contact, date_convocation, annee_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$nom, $prenom, $classe, $parent_nom, $parent_contact, $date_convocation ?: null, $annee_id]);
            $message = "Élève $prenom $nom ajouté avec succès !";
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Erreur lors de l\'ajout de l\'élève : ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Traitement de l'ajout de membre du conseil
if ($_POST['action'] ?? '' === 'add_teacher') {
    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $matiere = trim($_POST['matiere'] ?? '');
    
    if (empty($nom) || empty($prenom) || empty($matiere)) {
        $message = 'Tous les champs sont requis pour ajouter un membre du conseil.';
        $messageType = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO professeurs (nom, prenom, matiere, annee_id) 
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$nom, $prenom, $matiere, $annee_id]);
            $message = "Membre du conseil $prenom $nom ajouté avec succès !";
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Erreur lors de l\'ajout du membre : ' . $e->getMessage();
            $messageType = 'danger';
        }
    }
}

// Traitement de la création du conseil
if ($_POST['action'] ?? '' === 'create_conseil') {
    $date_conseil = $_POST['date_conseil'] ?? '';
    $motif_general = trim($_POST['motif_general'] ?? '');
    $recommandations = trim($_POST['recommandations'] ?? '');
    $eleves_selected = $_POST['eleves_selected'] ?? [];
    $professeurs_selected = $_POST['professeurs_selected'] ?? [];
    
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
            
            // Association des élèves
            foreach ($eleves_selected as $eleve_id) {
                $motif = trim($_POST["motif_$eleve_id"] ?? '');
                $piece_justificative = '';
                
                // Upload de la pièce justificative pour cet élève
                if (isset($_FILES["piece_$eleve_id"]) && $_FILES["piece_$eleve_id"]['tmp_name']) {
                    $piece_justificative = uploadFile($_FILES["piece_$eleve_id"], ['pdf', 'jpg', 'jpeg', 'png']);
                }
                
                $stmt = $pdo->prepare("
                    INSERT INTO eleve_conseil (eleve_id, conseil_id, motif, piece_justificative) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$eleve_id, $conseil_id, $motif, $piece_justificative]);
            }
            
            // Association des professeurs
            if (!empty($professeurs_selected)) {
                foreach ($professeurs_selected as $prof_id) {
                    $stmt = $pdo->prepare("
                        INSERT INTO prof_conseil (professeur_id, conseil_id) 
                        VALUES (?, ?)
                    ");
                    $stmt->execute([$prof_id, $conseil_id]);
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
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouveau Conseil - <?php echo escape($annee['libelle']); ?> | Conseils de Discipline</title>
    <link rel="icon" type="image/png" href="assets/images/CJ.png"> <!-- Ajout du logo -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Harmonisation des couleurs avec dashboard.php */
        :root {
            --cerap-blue: #1a3b5c;
            --cerap-gold: #c8aa6e;
            --cerap-light-blue: #2c5aa0;
            --cerap-success: #28a745;
            --cerap-danger: #dc3545;
            --cerap-light-gray: #f8f9fa;
        }

        body {
            margin: 40px; 
            padding: 0;
            box-sizing: border-box;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 2rem;
            background: linear-gradient(135deg, var(--cerap-blue), var(--cerap-light-blue));
            color: white;
        }

        .header-content h1 {
            margin: 0;
            font-size: 1.5rem;
        }

        .header-content p {
            margin: 0;
            font-size: 1rem;
            color: var(--cerap-gold);
        }

        .btn-quick-add {
            margin: 0 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--cerap-success);
            color: white;
            border: none;
            border-radius: 25px;
            cursor: pointer;
            font-weight: bold;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-quick-add:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
        }

        .card {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            background: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .card-header {
            background: var(--cerap-light-blue);
            color: white;
            padding: 1rem;
            border-radius: 8px 8px 0 0;
            font-weight: bold;
        }

        .card-body {
            padding: 1rem;
        }

        .empty-state {
            text-align: center;
            padding: 2rem;
            background: var(--cerap-light-gray);
            border-radius: 8px;
            margin: 1rem 0;
        }

        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--cerap-light-blue);
        }

        .file-input-label {
            display: inline-block;
            padding: 0.5rem 1rem;
            background: var(--cerap-light-blue);
            color: white;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .file-input-label:hover {
            background: var(--cerap-blue);
        }

        .btn-outline-primary {
            color: var(--cerap-light-blue);
            border: 1px solid var(--cerap-light-blue);
            background: none;
            transition: all 0.3s ease;
        }

        .btn-outline-primary:hover {
            background: var(--cerap-light-blue);
            color: white;
        }
    </style>
</head>
<body>
    <header>
        <div class="header-content">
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
                <?php echo escape($message); ?>
            </div>
        <?php endif; ?>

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

        <div class="card fade-in">
            <div class="card-header">
                <h2><i class="fas fa-calendar-alt"></i> Informations générales du conseil</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create_conseil">

                    <div class="form-group">
                        <label for="date_conseil">Date du conseil :</label>
                        <input type="date" id="date_conseil" name="date_conseil" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="motif_general">Motif général :</label>
                        <textarea id="motif_general" name="motif_general" class="form-control" rows="3" required></textarea>
                    </div>
                    <div class="form-group">
                        <label for="recommandations">Recommandations :</label>
                        <textarea id="recommandations" name="recommandations" class="form-control" rows="4"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="convocation">Convocation (PDF) :</label>
                        <input type="file" id="convocation" name="convocation" accept=".pdf">
                    </div>
                    <div class="form-group">
                        <label for="pv">Procès-verbal (PDF) :</label>
                        <input type="file" id="pv" name="pv" accept=".pdf">
                    </div>
                    <div class="form-group">
                        <label for="decision">Décision (PDF) :</label>
                        <input type="file" id="decision" name="decision" accept=".pdf">
                    </div>

                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fas fa-check"></i> Créer le Conseil
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal pour ajouter un élève -->
    <div id="modalEleve" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Ajouter un nouvel élève</h3>
                <span class="close" onclick="fermerModalEleve()">&times;</span>
            </div>
            <div class="modal-body">
                <form method="POST" action="" id="formEleve">
                    <input type="hidden" name="action" value="add_student">
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label for="modal_nom">Nom de l'élève :</label>
                            <input type="text" id="modal_nom" name="nom" class="form-control" required>
                        </div>
                        <div class="form-group col-6">
                            <label for="modal_prenom">Prénom :</label>
                            <input type="text" id="modal_prenom" name="prenom" class="form-control" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-4">
                            <label for="modal_classe">Classe :</label>
                            <input type="text" id="modal_classe" name="classe" class="form-control" required placeholder="Ex: 6èmeA, CM2...">
                        </div>
                        <div class="form-group col-4">
                            <label for="modal_parent_nom">Nom du parent/tuteur :</label>
                            <input type="text" id="modal_parent_nom" name="parent_nom" class="form-control" required>
                        </div>
                        <div class="form-group col-4">
                            <label for="modal_parent_contact">Contact parent :</label>
                            <input type="text" id="modal_parent_contact" name="parent_contact" class="form-control" required placeholder="Téléphone ou email">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="modal_date_convocation">Date de convocation (optionnel) :</label>
                        <input type="date" id="modal_date_convocation" name="date_convocation" class="form-control">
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
                <form method="POST" action="" id="formMembre">
                    <input type="hidden" name="action" value="add_teacher">
                    <div class="form-row">
                        <div class="form-group col-4">
                            <label for="modal_prof_nom">Nom :</label>
                            <input type="text" id="modal_prof_nom" name="nom" class="form-control" required>
                        </div>
                        <div class="form-group col-4">
                            <label for="modal_prof_prenom">Prénom :</label>
                            <input type="text" id="modal_prof_prenom" name="prenom" class="form-control" required>
                        </div>
                        <div class="form-group col-4">
                            <label for="modal_matiere">Matière/Fonction :</label>
                            <input type="text" id="modal_matiere" name="matiere" class="form-control" required placeholder="Ex: Mathématiques, CPE, Proviseur...">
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

    <script>
        // Fonctions pour les modals
        function ouvrirModalEleve() {
            document.getElementById('modalEleve').style.display = 'block';
            // Vider le formulaire
            document.getElementById('formEleve').reset();
            // Focus sur le premier champ
            setTimeout(() => document.getElementById('modal_nom').focus(), 100);
        }

        function fermerModalEleve() {
            document.getElementById('modalEleve').style.display = 'none';
        }

        function ouvrirModalMembre() {
            document.getElementById('modalMembre').style.display = 'block';
            // Vider le formulaire
            document.getElementById('formMembre').reset();
            // Focus sur le premier champ
            setTimeout(() => document.getElementById('modal_prof_nom').focus(), 100);
        }

        function fermerModalMembre() {
            document.getElementById('modalMembre').style.display = 'none';
        }

        // Fermer les modals en cliquant en dehors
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

        // Fonction pour afficher/masquer les détails d'un élève
        function toggleStudentDetails(eleveId) {
            const checkbox = document.querySelector(`input[value="${eleveId}"]`);
            const details = document.getElementById(`details_${eleveId}`);
            const studentCard = details.closest('.student-card');
            
            if (checkbox.checked) {
                details.style.display = 'block';
                studentCard.style.borderColor = '#3498db';
                studentCard.style.backgroundColor = '#f8f9ff';
            } else {
                details.style.display = 'none';
                studentCard.style.borderColor = '#e9ecef';
                studentCard.style.backgroundColor = 'transparent';
                
                // Réinitialiser les champs
                const motifField = document.getElementById(`motif_${eleveId}`);
                const pieceField = document.getElementById(`piece_${eleveId}`);
                if (motifField) motifField.value = '';
                if (pieceField) pieceField.value = '';
            }
        }

        // Fonction pour ajouter un participant
        function ajouterParticipant() {
            const container = document.getElementById('autres_participants_container');
            const newParticipant = document.createElement('div');
            newParticipant.className = 'participant-row';
            newParticipant.style.cssText = 'border: 1px solid #dee2e6; border-radius: 4px; padding: 1rem; margin-bottom: 1rem;';
            
            newParticipant.innerHTML = `
                <div class="form-row">
                    <div class="form-group">
                        <label>Nom :</label>
                        <input type="text" name="participant_nom[]" class="form-control" placeholder="Nom du participant">
                    </div>
                    <div class="form-group">
                        <label>Prénom :</label>
                        <input type="text" name="participant_prenom[]" class="form-control" placeholder="Prénom">
                    </div>
                    <div class="form-group">
                        <label>Fonction :</label>
                        <input type="text" name="participant_fonction[]" class="form-control" placeholder="Ex: Proviseur, CPE, Parent...">
                    </div>
                    <div class="form-group">
                        <label>Type :</label>
                        <select name="participant_type[]" class="form-control">
                            <option value="administration">Administration</option>
                            <option value="parent">Parent</option>
                            <option value="autre">Autre</option>
                        </select>
                    </div>
                </div>
                <button type="button" onclick="supprimerParticipant(this)" class="btn btn-sm btn-danger" style="margin-top: 0.5rem;">
                    ❌ Supprimer
                </button>
            `;
            
            container.appendChild(newParticipant);
        }

        // Fonction pour supprimer un participant
        function supprimerParticipant(button) {
            const container = document.getElementById('autres_participants_container');
            if (container.children.length > 1) {
                button.parentElement.remove();
            } else {
                alert('Vous devez conserver au moins un participant.');
            }
        }

        // Gestion des fichiers
        document.querySelectorAll('input[type="file"]').forEach(function(input) {
            input.addEventListener('change', function() {
                const label = this.nextElementSibling;
                const originalText = label.textContent;
                
                if (this.files && this.files.length > 0) {
                    const fileName = this.files[0].name;
                    if (fileName.length > 30) {
                        label.textContent = `✅ ${fileName.substring(0, 30)}...`;
                    } else {
                        label.textContent = `✅ ${fileName}`;
                    }
                    label.style.color = '#27ae60';
                } else {
                    label.textContent = originalText;
                    label.style.color = '';
                }
            });
        });

        // Validation du formulaire principal
        document.querySelector('form[action=""][method="POST"]').addEventListener('submit', function(e) {
            // Ne pas intercepter les formulaires des modals
            if (this.id === 'formEleve' || this.id === 'formMembre') {
                return true;
            }
            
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
                
                if (!motifField.value.trim()) {
                    missingMotif = true;
                    missingMotifNames.push(eleveName);
                    motifField.style.borderColor = '#e74c3c';
                    motifField.style.backgroundColor = '#fdf2f2';
                }
            });

            if (missingMotif) {
                e.preventDefault();
                alert(`❌ Veuillez saisir un motif pour chaque élève sélectionné.\n\nÉlèves sans motif :\n- ${missingMotifNames.join('\n- ')}`);
                
                // Scroller vers le premier élève sans motif
                const firstMissing = document.querySelector('input[style*="border-color: rgb(231, 76, 60)"]');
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

        // Réinitialiser le style des champs lors de la saisie
        document.addEventListener('input', function(e) {
            if (e.target.matches('textarea[id^="motif_"]')) {
                e.target.style.borderColor = '';
                e.target.style.backgroundColor = '';
            }
        });

        // Animation et initialisation au chargement
        document.addEventListener('DOMContentLoaded', function() {
            // Animations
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
            
            // Gestion des raccourcis clavier
            document.addEventListener('keydown', function(e) {
                // Échap pour fermer les modals
                if (e.key === 'Escape') {
                    fermerModalEleve();
                    fermerModalMembre();
                }
                
                // Ctrl+E pour ajouter un élève
                if (e.ctrlKey && e.key === 'e') {
                    e.preventDefault();
                    ouvrirModalEleve();
                }
                
                // Ctrl+M pour ajouter un membre
                if (e.ctrlKey && e.key === 'm') {
                    e.preventDefault();
                    ouvrirModalMembre();
                }
            });
            
            // Message d'aide pour les raccourcis
            console.log('💡 Raccourcis disponibles:\n- Ctrl+E : Ajouter un élève\n- Ctrl+M : Ajouter un membre\n- Échap : Fermer les modals');
        });

        // Fonction pour actualiser la page après ajout (optionnel)
        function actualiserApresAjout() {
            // Cette fonction peut être appelée après un ajout réussi
            // pour actualiser les listes sans recharger complètement la page
            setTimeout(function() {
                window.location.reload();
            }, 1500);
        }

        // Auto-save du formulaire en cours (localStorage)
        function sauvegarderBrouillon() {
            const formData = {
                date_conseil: document.getElementById('date_conseil')?.value || '',
                motif_general: document.getElementById('motif_general')?.value || '',
                recommandations: document.getElementById('recommandations')?.value || '',
                timestamp: new Date().getTime()
            };
            
            try {
                localStorage.setItem('conseil_brouillon', JSON.stringify(formData));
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
                        if (data.date_conseil) document.getElementById('date_conseil').value = data.date_conseil;
                        if (data.motif_general) document.getElementById('motif_general').value = data.motif_general;
                        if (data.recommandations) document.getElementById('recommandations').value = data.recommandations;
                        
                        // Afficher une notification
                        const notification = document.createElement('div');
                        notification.className = 'alert alert-info';
                        notification.innerHTML = '💾 Un brouillon de conseil a été restauré automatiquement.';
                        notification.style.position = 'fixed';
                        notification.style.top = '10px';
                        notification.style.right = '10px';
                        notification.style.zIndex = '9999';
                        notification.style.maxWidth = '300px';
                        document.body.appendChild(notification);
                        
                        setTimeout(() => notification.remove(), 5000);
                    }
                }
            } catch (e) {
                console.log('Impossible de charger le brouillon');
            }
        }

        // Auto-save périodique
        setInterval(sauvegarderBrouillon, 30000); // Toutes les 30 secondes

        // Charger le brouillon au démarrage
        window.addEventListener('load', chargerBrouillon);

        // Nettoyer le brouillon après création réussie
        document.querySelector('form[method="POST"]').addEventListener('submit', function(e) {
            if (this.querySelector('input[name="action"][value="create_conseil"]')) {
                localStorage.removeItem('conseil_brouillon');
            }
        });
    </script>
</body>
</html>