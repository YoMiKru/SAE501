<?php
session_start();

if (!isset($_SESSION['email']) || $_SESSION['statut'] !== 'admin' || !isset($_SESSION['token'])) {
    header("Location: /pages/login.php");
    exit();
}

$id = $_POST['id'];

error_log("LOG : " . $id);

$ch = curl_init("http://api_products:8001/products/" . $id);

curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

// On ajoute le token à la requête
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $_SESSION['token']
]);

$response = curl_exec($ch);
curl_close($ch);

// Décodage de la réponse JSON
$data = json_decode($response, true);

// Vérification du statut
if (isset($data['status']) && $data['status'] === "Success") {
    echo "<script>
        alert('Produit supprimé avec succès !');
        window.history.back();
    </script>";
} else {
    echo "<script>
        alert('Erreur lors de la suppression du produit.');
        window.history.back();
    </script>";
}

?>