<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?php echo $data['title']; ?></title>
    <style>
        body { 
            font-family: sans-serif; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            height: 100vh; 
            background-color: #f0f2f5; 
        }
        .card { 
            background: white; 
            padding: 40px; 
            border-radius: 10px; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.1); 
            text-align: center; 
        }
        h1 { color: #2ecc71; }
    </style>
</head>
<body>
    <div class="card">
        <h1><?php echo $data['message']; ?></h1>
        <p>Database: <b><?php echo DB_NAME; ?></b></p>
        <p>Host: <b><?php echo DB_HOST; ?></b></p>
        <hr>
        <p style="color: #777;">Hệ thống MVC đã sẵn sàng để code.</p>
    </div>
</body>
</html>