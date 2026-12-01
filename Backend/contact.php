<?php
require_once "config.php";

$method = $_SERVER["REQUEST_METHOD"];

try {
    if ($method === "POST") {
        $data = getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        $name = trim($data["name"] ?? $data["full_name"] ?? $data["fullName"] ?? "");
        $email = trim($data["email"] ?? "");
        $phone = trim($data["phone"] ?? "");
        $subject = trim($data["subject"] ?? "");
        $message = trim($data["message"] ?? "");

        if ($name === "" || $email === "" || $subject === "" || $message === "") {
            sendResponse(false, "Name, email, subject, and message are required.", null, 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            sendResponse(false, "Enter a valid email address.", null, 400);
        }

        if ($phone !== "" && !preg_match("/^0\d{9}$/", $phone)) {
            sendResponse(false, "Phone number must start with 0 and be exactly 10 digits.", null, 400);
        }

        $sql = "
            INSERT INTO contact_messages (name, email, phone, subject, message, status, created_at)
            VALUES (:name, :email, :phone, :subject, :message, 'new', NOW())
        ";
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            "name" => $name,
            "email" => $email,
            "phone" => $phone,
            "subject" => $subject,
            "message" => $message
        ]);

        sendResponse(true, "Your message has been sent successfully.", [
            "id" => $conn->lastInsertId()
        ], 201);
    }

    if ($method === "GET") {
        $id = $_GET["id"] ?? null;

        if ($id) {
            $stmt = $conn->prepare("SELECT * FROM contact_messages WHERE id = :id LIMIT 1");
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            $stmt->execute();
            $message = $stmt->fetch();

            if (!$message) {
                sendResponse(false, "Contact message not found.", null, 404);
            }

            sendResponse(true, "Contact message loaded.", $message);
        }

        $stmt = $conn->prepare("SELECT * FROM contact_messages ORDER BY created_at DESC");
        $stmt->execute();
        sendResponse(true, "Contact messages loaded.", $stmt->fetchAll());
    }

    if ($method === "PUT") {
        $data = getJsonInput();
        $id = $data["id"] ?? $_GET["id"] ?? null;
        $status = trim($data["status"] ?? "");

        if (!$id || $status === "") {
            sendResponse(false, "Message ID and status are required.", null, 400);
        }

        $allowedStatuses = ["new", "read", "replied", "archived"];
        if (!in_array($status, $allowedStatuses, true)) {
            sendResponse(false, "Status must be new, read, replied, or archived.", null, 400);
        }

        $stmt = $conn->prepare("
            UPDATE contact_messages
            SET status = :status
            WHERE id = :id
        ");
        $stmt->execute([
            "status" => $status,
            "id" => $id
        ]);

        if ($stmt->rowCount() === 0) {
            sendResponse(false, "Contact message not found or no changes made.", null, 404);
        }

        sendResponse(true, "Contact message updated successfully.");
    }

    if ($method === "DELETE") {
        $data = getJsonInput();
        $id = $data["id"] ?? $_GET["id"] ?? null;

        if (!$id) {
            sendResponse(false, "Message ID is required.", null, 400);
        }

        $stmt = $conn->prepare("DELETE FROM contact_messages WHERE id = :id");
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();

        if ($stmt->rowCount() === 0) {
            sendResponse(false, "Contact message not found.", null, 404);
        }

        sendResponse(true, "Contact message deleted successfully.");
    }

    sendResponse(false, "Request method is not allowed.", null, 405);
} catch (PDOException $e) {
    sendResponse(false, "Contact operation failed.", null, 500);
}
?>
