<?php
// Désactiver l'affichage des erreurs pour éviter les problèmes avec le PDF
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

// Add this code temporarily at the top of generer_convocation.php
$tcpdf_file = dirname(__FILE__) . '/lib/tcpdf/tcpdf.php';
if (!file_exists($tcpdf_file)) {
    die("TCPDF not found at: " . $tcpdf_file);
}

// Define TCPDF path constants
define('K_PATH_MAIN', dirname(__FILE__) . '/lib/tcpdf/');
define('K_PATH_URL', '/lib/tcpdf/');
define('K_PATH_FONTS', K_PATH_MAIN . 'fonts/');
define('K_PATH_CACHE', K_PATH_MAIN . 'cache/');
define('K_PATH_IMAGES', K_PATH_MAIN . 'images/');

// Include TCPDF
require_once('lib/tcpdf/tcpdf.php');
require_once('includes/db.php');

// Configuration de la locale française
setlocale(LC_TIME, 'fr_FR.UTF-8', 'fr_FR', 'french');

// Fonction pour convertir la date en français
function dateToFrench($date) {
    $months = [
        'January' => 'janvier',
        'February' => 'février', 
        'March' => 'mars',
        'April' => 'avril',
        'May' => 'mai',
        'June' => 'juin',
        'July' => 'juillet',
        'August' => 'août',
        'September' => 'septembre',
        'October' => 'octobre',
        'November' => 'novembre',
        'December' => 'décembre'
    ];
    
    $days = [
        'Monday' => 'lundi',
        'Tuesday' => 'mardi',
        'Wednesday' => 'mercredi',
        'Thursday' => 'jeudi',
        'Friday' => 'vendredi',
        'Saturday' => 'samedi',
        'Sunday' => 'dimanche'
    ];
    
    $english_date = date('l d F Y', strtotime($date));
    
    foreach ($days as $en => $fr) {
        $english_date = str_replace($en, $fr, $english_date);
    }
    
    foreach ($months as $en => $fr) {
        $english_date = str_replace($en, $fr, $english_date);
    }
    
    return $english_date;
}

// Vérifier les paramètres
if (empty($_GET['eleve_id']) || empty($_GET['conseil_id'])) {
    die("<div style='text-align:center; margin-top:50px;'>
        <h3 style='color:#dc3545'>Paramètres manquants</h3>
        <p>Les identifiants de l'élève et du conseil sont requis.</p>
        <a href='dashboard.php' class='btn btn-primary'>Retour au tableau de bord</a>
    </div>");
}

$eleve_id = (int)$_GET['eleve_id'];
$conseil_id = (int)$_GET['conseil_id'];

class ConvocationPDF extends TCPDF {
    public function Header() {
        // Logo
        $this->Image('assets/images/logo-cerap.png', 15, 10, 30);
        
        // En-tête simplifié selon votre demande
        $this->SetFont('helvetica', 'B', 14);
        $this->Cell(0, 5, 'CERAP UNIVERSITÉ JÉSUITE', 0, 1, 'C');
        $this->SetFont('helvetica', 'B', 12);
        $this->Cell(0, 5, 'CONSEIL DE DISCIPLINE', 0, 1, 'C');
        
        // Ligne de séparation
        $this->Line(15, 35, 195, 35);
    }

    public function Footer() {
        $this->SetY(-15);
        $this->SetFont('helvetica', 'I', 8);
        $this->Cell(0, 10, 'Page '.$this->getAliasNumPage().'/'.$this->getAliasNbPages(), 0, 0, 'C');
    }
}

// Listes des options pour les dropdowns
$niveaux_disponibles = [
    'Licence ' => 'L1',
    'Master ' => 'M2'
];

$departements_disponibles = [
    "Sciences Juridiques, Politique et de l'Administration (SJPA)", 
    'Science Economie et de Gestion (SEG)',  
    'Genie Informatique (GI)',
    'Science Agronomique (SA)'
];

$responsables_disponibles = [
    "Justin ILBOUDO,SJ,PhD",
    "Abel N'DJONON,SJ,PhD", 
    'Martin Claude DOMFANG,SJ,PhD', 
    'prof Kati COULIBALY'
];

// Récupérer les données
try {
    // Récupérer les informations de l'élève
    $stmt = $pdo->prepare("
        SELECT 
            e.nom,
            e.prenom,
            e.classe,
            e.niveau,
            e.departement,
            e.parent_nom,
            e.parent_contact,
            e.responsable
        FROM eleves e
        WHERE e.id = ?
    ");
    
    $stmt->execute([$eleve_id]);
    $eleve = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$eleve) {
        die("<div style='text-align:center; margin-top:50px;'>
            <h3 style='color:#dc3545'>Élève non trouvé</h3>
            <p>Veuillez sélectionner un élève valide.</p>
            <a href='dashboard.php' class='btn btn-primary'>Retour</a>
        </div>");
    }

    // Formulaire pour les détails de la convocation
    if (!isset($_POST['submit'])) {
        echo "
        <!DOCTYPE html>
        <html lang='fr'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Générer Convocation</title>
            <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.1.3/css/bootstrap.min.css'>
            <link rel='stylesheet' href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css'>
            <style>
                body {
                    background: linear-gradient(135deg, #1a3b5c 0%, #2c5f7d 100%);
                    min-height: 100vh;
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                }
                .form-container {
                    max-width: 900px;
                    margin: 30px auto;
                    padding: 40px;
                    background: #fff;
                    border-radius: 15px;
                    box-shadow: 0 15px 35px rgba(26, 59, 92, 0.3);
                    animation: slideIn 0.6s ease-out;
                }
                @keyframes slideIn {
                    from {
                        opacity: 0;
                        transform: translateY(30px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                .form-group {
                    margin-bottom: 25px;
                }
                .form-control, .form-select {
                    padding: 12px 15px;
                    border-radius: 8px;
                    border: 2px solid #e1e5e9;
                    transition: all 0.3s ease;
                }
                .form-control:focus, .form-select:focus {
                    border-color: #1a3b5c;
                    box-shadow: 0 0 0 0.2rem rgba(26, 59, 92, 0.25);
                }
                .section-header {
                    background: linear-gradient(135deg, #1a3b5c, #2c5f7d);
                    color: white;
                    padding: 15px 20px;
                    border-radius: 10px;
                    margin: 30px 0 20px 0;
                }
                .section-header h5 {
                    margin: 0;
                    font-weight: 600;
                }
                .btn-generate {
                    background: linear-gradient(135deg, #1a3b5c, #2c5f7d);
                    border: none;
                    padding: 15px 35px;
                    font-weight: 600;
                    border-radius: 8px;
                    transition: all 0.3s ease;
                    color: white;
                }
                .btn-generate:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 8px 25px rgba(26, 59, 92, 0.4);
                    color: white;
                    background: linear-gradient(135deg, #0f2a3f, #1a3b5c);
                }
                .required {
                    color: #dc3545;
                    font-weight: bold;
                }
                .form-label {
                    font-weight: 600;
                    color: #495057;
                    margin-bottom: 8px;
                }
                .form-label i {
                    color: #1a3b5c;
                    margin-right: 8px;
                    width: 16px;
                }
                .text-primary {
                    color: #1a3b5c !important;
                }
                .btn-secondary {
                    background: #6c757d;
                    border-color: #6c757d;
                }
                .btn-secondary:hover {
                    background: #5a6268;
                    border-color: #545b62;
                    transform: translateY(-1px);
                }
            </style>
        </head>
        <body>
            <div class='form-container'>
                <div class='text-center mb-4'>
                    <h2 class='text-primary'>
                        <i class='fas fa-file-pdf'></i> Générer la convocation
                    </h2>
                    <p class='text-muted'>Remplissez les informations pour générer la convocation au conseil de discipline</p>
                </div>
                
                <form method='POST' action='' class='needs-validation' novalidate>
                    <input type='hidden' name='eleve_id' value='{$eleve_id}'>
                    
                    <!-- Section Informations de l'élève -->
                    <div class='section-header'>
                        <h5><i class='fas fa-user-edit'></i> Informations de l'élève</h5>
                    </div>
                    
                    <div class='row'>
                        <div class='col-md-6'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-user'></i>Nom <span class='required'>*</span></label>
                                <input type='text' name='nom' class='form-control' value='{$eleve['nom']}' required>
                            </div>
                        </div>
                        <div class='col-md-6'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-user'></i>Prénom <span class='required'>*</span></label>
                                <input type='text' name='prenom' class='form-control' value='{$eleve['prenom']}' required>
                            </div>
                        </div>
                    </div>
                    
                    <div class='row'>
                        <div class='col-md-4'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-chalkboard'></i>Classe <span class='required'>*</span></label>
                                <input type='text' name='classe' class='form-control' value='{$eleve['classe']}' required>
                            </div>
                        </div>
                        <div class='col-md-4'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-graduation-cap'></i>Niveau <span class='required'>*</span></label>
                                <select name='niveau' class='form-select' required>
                                    <option value=''>Sélectionner un niveau</option>";
                                    
        foreach ($niveaux_disponibles as $niveau_complet => $niveau_court) {
            $selected = ($eleve['niveau'] === $niveau_complet || $eleve['niveau'] === $niveau_court) ? 'selected' : '';
            echo "<option value='{$niveau_complet}' {$selected}>{$niveau_complet}</option>";
        }
        
        echo "                </select>
                            </div>
                        </div>
                        <div class='col-md-4'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-building'></i>Département</label>
                                <select name='departement' class='form-select'>
                                    <option value=''>Sélectionner un département</option>";
                                    
        foreach ($departements_disponibles as $dept) {
            $selected = ($eleve['departement'] === $dept) ? 'selected' : '';
            echo "<option value='{$dept}' {$selected}>{$dept}</option>";
        }
        
        echo "                </select>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Section Détails de la convocation -->
                    <div class='section-header'>
                        <h5><i class='fas fa-calendar-alt'></i> Détails de la convocation</h5>
                    </div>
                    
                    <div class='row'>
                        <div class='col-md-3'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-venus-mars'></i>Sexe <span class='required'>*</span></label>
                                <select name='sexe' class='form-select' required>
                                    <option value=''>Sélectionner</option>
                                    <option value='M'>Masculin</option>
                                    <option value='F'>Féminin</option>
                                </select>
                            </div>
                        </div>
                        <div class='col-md-3'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-calendar'></i>Date <span class='required'>*</span></label>
                                <input type='date' name='date_conseil' class='form-control' required>
                            </div>
                        </div>
                        <div class='col-md-3'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-clock'></i>Heure <span class='required'>*</span></label>
                                <input type='time' name='heure_conseil' class='form-control' required>
                            </div>
                        </div>
                        <div class='col-md-3'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-door-open'></i>Salle/Lieu <span class='required'>*</span></label>
                                <input type='text' name='salle' class='form-control' required placeholder='Ex: Salle de conférence'>
                            </div>
                        </div>
                    </div>
                    
                    <div class='row'>
                        <div class='col-md-12'>
                            <div class='form-group'>
                                <label class='form-label'><i class='fas fa-user-tie'></i>Responsable signataire <span class='required'>*</span></label>
                                <select name='responsable_signataire' class='form-select' required>
                                    <option value=''>Sélectionner un responsable</option>";
                                    
        foreach ($responsables_disponibles as $responsable) {
            $selected = (isset($eleve['responsable']) && $eleve['responsable'] === $responsable) ? 'selected' : '';
            echo "<option value=\"" . htmlspecialchars($responsable, ENT_QUOTES, 'UTF-8') . "\" {$selected}>{$responsable}</option>";

        }
        
        echo "                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class='form-group'>
                        <label class='form-label'><i class='fas fa-exclamation-triangle'></i>Motif de la convocation <span class='required'>*</span></label>
                        <textarea name='motif' class='form-control' rows='5' required 
                                  placeholder='Décrivez en détail le motif de la convocation au conseil de discipline...'></textarea>
                        <small class='form-text text-muted'>Soyez précis dans la description du motif</small>
                    </div>
                    
                    <div class='text-center mt-4'>
                        <button type='button' class='btn btn-secondary me-3' onclick='history.back()'>
                            <i class='fas fa-arrow-left'></i> Retour
                        </button>
                        <button type='submit' name='submit' class='btn btn-generate'>
                            <i class='fas fa-file-pdf'></i> Générer la convocation PDF
                        </button>
                    </div>
                </form>
            </div>
            
            <script>
                // Validation du formulaire
                (function() {
                    'use strict';
                    window.addEventListener('load', function() {
                        var forms = document.getElementsByClassName('needs-validation');
                        var validation = Array.prototype.filter.call(forms, function(form) {
                            form.addEventListener('submit', function(event) {
                                if (form.checkValidity() === false) {
                                    event.preventDefault();
                                    event.stopPropagation();
                                }
                                form.classList.add('was-validated');
                            }, false);
                        });
                    }, false);
                })();
            </script>
        </body>
        </html>";
        exit;
    }

    // Traitement du formulaire et génération PDF
    $sexe = $_POST['sexe'] ?? 'M';
    $responsable_signataire = $_POST['responsable_signataire'] ?? $responsables_disponibles[0];
    
    // Validation des champs obligatoires
    $errors = [];
    if (empty($_POST['nom'])) $errors[] = "Le nom est requis";
    if (empty($_POST['prenom'])) $errors[] = "Le prénom est requis";
    if (empty($_POST['classe'])) $errors[] = "La classe est requise";
    if (empty($_POST['niveau'])) $errors[] = "Le niveau est requis";
    if (empty($_POST['sexe'])) $errors[] = "Le sexe est requis";
    if (empty($_POST['date_conseil'])) $errors[] = "La date est requise";
    if (empty($_POST['heure_conseil'])) $errors[] = "L'heure est requise";
    if (empty($_POST['salle'])) $errors[] = "La salle est requise";
    if (empty($_POST['responsable_signataire'])) $errors[] = "Le responsable signataire est requis";
    if (empty($_POST['motif'])) $errors[] = "Le motif est requis";
    
    if (!empty($errors)) {
        echo "<div style='text-align:center; margin-top:50px;'>";
        echo "<h3 style='color:#dc3545'>Erreurs dans le formulaire</h3>";
        foreach ($errors as $error) {
            echo "<p style='color:#dc3545'>• " . htmlspecialchars($error) . "</p>";
        }
        echo "<button onclick='history.back()' class='btn btn-primary'>Retour</button>";
        echo "</div>";
        exit;
    }
    
    // Récupération des données saisies dans le formulaire
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $classe = trim($_POST['classe']);
    $niveau = trim($_POST['niveau']);
    $departement = trim($_POST['departement'] ?? '');
    $responsable = trim($_POST['responsable'] ?? '');
    
    // Fonction pour déterminer la civilité et l'accord
    function getCiviliteAccord($sexe) {
        if ($sexe === 'F') {
            return [
                'civilite' => 'Madame',
                'etudiant' => 'étudiante',
                'convoque' => 'convoquée',
                'entendu' => 'entendue',
                'ponctuel' => 'ponctuelle',
                'present' => 'présente'
            ];
        } else {
            return [
                'civilite' => 'Monsieur',
                'etudiant' => 'étudiant',
                'convoque' => 'convoqué',
                'entendu' => 'entendu',
                'ponctuel' => 'ponctuel',
                'present' => 'présent'
            ];
        }
    }
    
    $civilite_accord = getCiviliteAccord($sexe);
    
    // Création du PDF avec TCPDF
    $pdf = new ConvocationPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator("CERAP Université Jésuite d'Abidjan");
    $pdf->SetAuthor("CERAP Université Jésuite d'Abidjan");
    $pdf->SetTitle('Convocation Conseil de Discipline');
    $pdf->SetMargins(20, 45, 20);
    $pdf->SetAutoPageBreak(TRUE, 25);

    // Ajouter une page
    $pdf->AddPage();

    // En-tête de la convocation
    $pdf->SetFont('helvetica', 'B', 18);
    $pdf->Cell(0, 12, 'CONVOCATION AU CONSEIL DE DISCIPLINE', 0, 1, 'C');
    $pdf->Ln(15);

    // Corps de la convocation avec accords selon le sexe et données du formulaire
    $pdf->SetFont('helvetica', '', 12);
    $pdf->SetTextColor(0, 0, 0);
    
    $texte = "Conformément aux règles prévues par le CERAP Université Jésuite dans son guide de l'étudiant,  ";
    $texte .= $civilite_accord['civilite'] . " " . strtoupper($nom) . ' ' . mb_convert_case($prenom, MB_CASE_TITLE, "UTF-8");
    $texte .= ", " . $civilite_accord['etudiant'] . " en classe de " . $classe;
    
  

    $texte .= ",\nvous êtes " . $civilite_accord['convoque'] . " au Conseil de Discipline prévu le ";
    
    // Utiliser la fonction pour convertir la date en français
    $texte .= dateToFrench($_POST['date_conseil']);
    $texte .= " à " . $_POST['heure_conseil'] . " en " . $_POST['salle'] . ", pour le motif suivant :\n\n";
    
    $pdf->MultiCell(0, 8, $texte, 0, 'J', 0, 1, '', '', true);
    
    // Motif en encadré
    $pdf->SetFillColor(245, 245, 245);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->MultiCell(0, 8, "MOTIF : " . $_POST['motif'], 1, 'L', true, 1, '', '', true);
    $pdf->Ln(8);
    
    // Suite du texte
    $pdf->SetFont('helvetica', '', 12);
    $texte_suite = "Vous serez " . $civilite_accord['entendu'] . " après une exposition des faits qui vous sont reprochés.\n\n";
    $texte_suite .= "Une décision sera ensuite prise par le Conseil réuni.\n\n";
    $texte_suite .= "Cette décision vous sera notifiée verbalement et par courrier.\n\n";
    $texte_suite .= "Je vous prie donc de prendre toutes les dispositions nécessaires pour être " . $civilite_accord['present'] . " et " . $civilite_accord['ponctuel'] . ".\n\n";
    $texte_suite .= "En cas d'empêchement, vous devez impérativement nous en informer par écrit avec les justificatifs appropriés.\n";
    
    $pdf->MultiCell(0, 8, $texte_suite, 0, 'J');

    // Signature avec date en français
    $pdf->Ln(20);
    $pdf->SetFont('helvetica', '', 11);
    $pdf->Cell(0, 8, 'Fait à Abidjan, le ' . dateToFrench(date('Y-m-d')), 0, 1, 'R');
    $pdf->Ln(5);
    $pdf->Cell(0, 8, 'Le Responsable,', 0, 1, 'R');
    $pdf->Ln(15);
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, $responsable_signataire, 0, 1, 'R');

    // Pied de page avec informations de contact
    $pdf->Ln(10);
    $pdf->SetFont('helvetica', 'I', 9);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->Cell(0, 5, 'CERAP Université Jésuite', 0, 1, 'C');
    $pdf->Cell(0, 5, 'Cocody Centre Mermoz - 08 BP 2088 Abidjan 08 - Tél: (+225) 22 48 28 00', 0, 1, 'C');

    // Générer le PDF avec le nom saisi dans le formulaire
    $filename = 'Convocation_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $nom) . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $prenom) . '_' . date('Y-m-d') . '.pdf';
    
    // Nettoyer le buffer de sortie avant de générer le PDF
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    $pdf->Output($filename, 'I');

} catch (PDOException $e) {
    // Nettoyer le buffer de sortie en cas d'erreur
    if (ob_get_level()) {
        ob_end_clean();
    }
    die("<div style='text-align:center; margin-top:50px;'>
        <h3 style='color:#dc3545'>Erreur de base de données</h3>
        <p>Une erreur s'est produite lors de l'accès aux données.</p>
        <button onclick='history.back()' class='btn btn-primary'>Retour</button>
    </div>");
} catch (Exception $e) {
    // Nettoyer le buffer de sortie en cas d'erreur
    if (ob_get_level()) {
        ob_end_clean();
    }
    die("<div style='text-align:center; margin-top:50px;'>
        <h3 style='color:#dc3545'>Erreur</h3>
        <p>Une erreur inattendue s'est produite.</p>
        <button onclick='history.back()' class='btn btn-primary'>Retour</button>
    </div>");
}
?>

<style>
/* CSS pour améliorer l'apparence du formulaire */
.form-container {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
}

.student-info h5 {
    color: #007bff;
    margin-bottom: 15px;
}

.form-control:focus {
    border-color: #007bff;
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

.required {
    color: #dc3545;
    font-weight: bold;
}

.text-muted {
    font-size: 0.875rem;
    color: #6c757d !important;
}

/* Style pour les boutons */
.btn-generate {
    background: linear-gradient(135deg, #28a745, #34ce57);
    color: white;
    border: none;
    padding: 12px 30px;
    border-radius: 6px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-generate:hover {
    background: linear-gradient(135deg, #218838, #28a745);
    transform: translateY(-1px);
    box-shadow: 0 4px 15px rgba(40, 167, 69, 0.4);
    color: white;
}

/* Style pour les icônes */
.fas {
    margin-right: 8px;
    color: #007bff;
}

/* Animation pour le formulaire */
.form-container {
    animation: fadeIn 0.5s ease-in;
}

@keyframes fadeIn {
    from { 
        opacity: 0; 
        transform: translateY(20px); 
    }
    to { 
        opacity: 1; 
        transform: translateY(0); 
    }
}
</style>