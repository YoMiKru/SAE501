<?php

session_start();

if (!isset($_SESSION['email']) || $_SESSION['statut'] !== 'admin' || !isset($_SESSION['token'])) {
    header("Location: /pages/login.php");
    exit();
}


$nom = $_POST['nom'];
$prix = $_POST['prix'];
$bio = $_POST['bio'];
$producteur = $_POST['producteur'];

if ($producteur == "nouveau"){
    $producteur_nom = $_POST['producteur_nom'];
    $producteur_prenom = $_POST['producteur_prenom'];
    $producteur_ville = $_POST['producteur_ville'];
    }


error_log("Initialisation de l'ajout de produit : " . $nom);

$ch = curl_init("http://api_products:8001/products");

$postData = [
    "product_name" => $nom,
    "price" => $prix,
    "bio" => $bio,
    "producteur" => $producteur
];

// On ajoute le token à la requête
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $_SESSION['token']
]);

// Si on ajoute un nouveau producteur
if ($producteur == "nouveau") {
    $postData["producteur_nom"] = $producteur_nom;
    $postData["producteur_prenom"] = $producteur_prenom;
    $postData["producteur_ville"] = $producteur_ville;
}

// Ajout de l'image si elle existe
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $postData["image"] = new CURLFile(
        $_FILES['image']['tmp_name'],
        $_FILES['image']['type'],
        $_FILES['image']['name']
    );
}

curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
curl_close($ch);

// Décodage de la réponse JSON
$data = json_decode($response, true);

// Vérification du statut
if (isset($data['status']) && $data['status'] === "Success") {
    echo "<script>
        alert('Produit ajouté avec succès !');
        window.history.back();
    </script>";
} else {
    echo "<script>
        alert('Erreur lors de l\\'ajout du produit.');
        window.history.back();
    </script>";
}


?>