<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Portal login credentials</title>
</head>
<body style="font-family:Arial,sans-serif;color:#1f2937">
    <h2>Dar-e-Arqam Portal Login</h2>
    <p>Hello {{ $recipientName }},</p>
    <p>A {{ $role }} portal account has been created for you.</p>
    <p>
        <strong>Email:</strong> {{ $email }}<br>
        <strong>Temporary password:</strong> {{ $password }}
    </p>
    <p>Please sign in and change this temporary password after your first login.</p>
    <p>Regards,<br>Dar-e-Arqam Administration</p>
</body>
</html>
