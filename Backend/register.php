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

$firstName = trim($data["first_name"] ?? $data["firstName"] ?? "");
$lastName = trim($data["last_name"] ?? $data["lastName"] ?? "");
$email = trim($data["email"] ?? "");
$phone = trim($data["phone"] ?? "");
$password = $data["password"] ?? "";
$confirmPassword = $data["confirm_password"] ?? $data["confirmPassword"] ?? $password;

if ($firstName === "" || $lastName === "" || $email === "" || $phone === "" || $password === "") {
    sendResponse(false, "All required fields must be filled.", null, 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(false, "Enter a valid email address.", null, 400);
}

if (!preg_match("/^0\d{9}$/", $phone)) {
    sendResponse(false, "Phone number must start with 0 and be exactly 10 digits.", null, 400);
}

if (strlen($password) < 6) {
    sendResponse(false, "Password must be at least 6 characters.", null, 400);
}

if ($password !== $confirmPassword) {
    sendResponse(false, "Passwords do not match.", null, 400);
}

try {
    $checkSql = "SELECT id FROM users WHERE email = :email LIMIT 1";
    $checkStmt = $conn->prepare($checkSql);
    $checkStmt->bindParam(":email", $email);
    $checkStmt->execute();

    if ($checkStmt->fetch()) {
        sendResponse(false, "Email address already exists.", null, 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $fullName = $firstName . " " . $lastName;

    $insertSql = "
        INSERT INTO users (first_name, last_name, full_name, email, phone, password, role, created_at)
        VALUES (:first_name, :last_name, :full_name, :email, :phone, :password, 'user', NOW())
    ";
    $insertStmt = $conn->prepare($insertSql);
    $insertStmt->bindParam(":first_name", $firstName);
    $insertStmt->bindParam(":last_name", $lastName);
    $insertStmt->bindParam(":full_name", $fullName);
    $insertStmt->bindParam(":email", $email);
    $insertStmt->bindParam(":phone", $phone);
    $insertStmt->bindParam(":password", $passwordHash);
    $insertStmt->execute();

    sendResponse(true, "Registration successful.", [
        "id" => $conn->lastInsertId(),
        "first_name" => $firstName,
        "last_name" => $lastName,
        "full_name" => $fullName,
        "email" => $email,
        "phone" => $phone,
        "role" => "user"
    ], 201);
} catch (PDOException $e) {
    sendResponse(false, "Registration failed.", null, 500);
}
?>
