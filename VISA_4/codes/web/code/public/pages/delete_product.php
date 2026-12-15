<?php
session_start();

if (!isset($_SESSION['email']) || $_SESSION['statut'] !== 'admin') {
    header("Location: /pages/login.php");
    exit();
}

$products = [];

try {
    error_log("Initialisation des données des produits");

    $ch = curl_init("http://api_products:8001/products");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);

    $response = curl_exec($ch);

    if ($response === false) {
        throw new Exception(curl_error($ch));
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        throw new Exception("Code HTTP inattendu : " . $httpCode);
    }

    $data = json_decode($response, true);

    if (!is_array($data) || !isset($data['products']) || !is_array($data['products'])) {
        throw new Exception("Réponse JSON invalide");
    }

    $products = $data['products'];

} catch (Exception $e) {
    if (isset($ch) && is_resource($ch)) {
        curl_close($ch);
    }

    error_log("Appel de api_products échoué : " . $e->getMessage());
}

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Suppression d'un produit</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<?php include("/var/www/src/includes/header.php"); ?>
<?php include("/var/www/src/includes/menu.php"); ?>

<main>
    <h2>Suppression d'un produit</h2>
    <form method="POST" action="delete_action.php">
        <label>Produit à supprimer :</label><br>
        <select name="id" required>
            <option value="">-- Sélectionner --</option>
            <?php
            foreach ($products as $row) {
                echo "<option value='" . htmlspecialchars($row['NoProduit']) . "'>" . htmlspecialchars($row['Nom']) . "</option>";
            }
            ?>
        </select>
        
        <br><br>

        <!-- Captcha -->
        <div class="captcha-container">
            <label for="captcha">Recopiez le code :</label><br />
            <img id="captchaImage" src="/pages/captcha_generator.php" alt="Captcha"
                class="captcha-image" title="Cliquez pour rafraîchir"
                onclick="this.src='/pages/captcha_generator.php?' + Date.now();" /><br />
            <input type="text" id="captcha" name="captcha" required>
        </div><br>

        <button type="submit">Supprimer</button>
    </form>
</main>

<?php include("/var/www/src/includes/footer.php"); ?>
</body>
</html>
