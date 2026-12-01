<?php
require_once "config.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendResponse(false, "Only POST requests are allowed.", null, 405);
}

$data = getJsonInput();

// Also support normal form-data posts from HTML forms.
if (empty($data)) {
    $data = $_POST;
}

$email = trim($data["email"] ?? $data["username"] ?? "");
$password = $data["password"] ?? "";

if ($email === "" || $password === "") {
    sendResponse(false, "Email and password are required.", null, 400);
}

try {
    $sql = "
        SELECT id, first_name, last_name, full_name, email, phone, password, role
        FROM users
        WHERE email = :email
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(":email", $email);
    $stmt->execute();
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user["password"])) {
        sendResponse(false, "Invalid email or password.", null, 401);
    }

    sendResponse(true, "Login successful.", [
        "id" => $user["id"],
        "first_name" => $user["first_name"],
        "last_name" => $user["last_name"],
        "full_name" => $user["full_name"],
        "email" => $user["email"],
        "phone" => $user["phone"],
        "role" => $user["role"]
    ]);
} catch (PDOException $e) {
    sendResponse(false, "Login failed.", null, 500);
}
?>
