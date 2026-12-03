<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !isset($_POST['email'], $_POST['password'])) {
    header('Location: /pages/login.php');
    exit();
}

$id = $_POST['id'];

error_log("LOG : " . $id);

$ch = curl_init("http://api_products:8001/products/" . $id);

curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
curl_close($ch);

// Décodage de la réponse JSON
$data = json_decode($response, true);

// Vérification du statut
if (isset($data['status']) && $data['status'] === "Success") {
    echo "<script>
        alert('Produit supprimé avec succès !');
    </script>";
} else {
    echo "<script>
        alert('Erreur lors de la suppression du produit.');
    </script>";
}

?>