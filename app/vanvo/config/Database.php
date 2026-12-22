<?php
class Database {
    private $host = DB_HOST;
    private $user = DB_USER;
    private $pass = DB_PASS;
    private $dbname = DB_NAME;

    private $dbh;
    private $stmt;
    private $error;

    public function __construct() {
        $dsn = 'mysql:host=' . $this->host . ';dbname=' . $this->dbname;
        $options = array(
            PDO::ATTR_PERSISTENT => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        );

        try {
            $this->dbh = new PDO($dsn, $this->user, $this->pass, $options);
        } catch(PDOException $e) {
            $this->error = $e->getMessage();
            // Do not show connection details (user, host) to the visitor.
            error_log('Database connection failed: ' . $this->error);
            http_response_code(500);
            exit('Không thể kết nối cơ sở dữ liệu. Vui lòng kiểm tra cấu hình.');
        }
    }

    public function query($sql) {
        $this->stmt = $this->dbh->prepare($sql);
    }

    public function bind($param, $value, $type = null) {
        if(is_null($type)) {
            switch(true) {
                case is_int($value): $type = PDO::PARAM_INT; break;
                case is_bool($value): $type = PDO::PARAM_BOOL; break;
                case is_null($value): $type = PDO::PARAM_NULL; break;
                default: $type = PDO::PARAM_STR;
            }
        }
        $this->stmt->bindValue($param, $value, $type);
    }

    public function execute() {
        return $this->stmt->execute();
    }

    public function resultSet() {
        $this->execute();
        return $this->stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function single() {
        $this->execute();
        return $this->stmt->fetch(PDO::FETCH_OBJ);
    }

    public function rowCount() {
        return $this->stmt->rowCount();
    }
    
    // Hàm lấy ID vừa insert (Quan trọng cho logic tạo tòa nhà)
    public function lastInsertId() {
        return $this->dbh->lastInsertId();
    }
    // 1. Bắt đầu giao dịch
    public function beginTransaction() {
        return $this->dbh->beginTransaction();
    }

    // 2. Xác nhận (Lưu) giao dịch
    public function commit() {
        return $this->dbh->commit();
    }

    // 3. Hoàn tác (Hủy) giao dịch nếu lỗi
    public function rollBack() {
        return $this->dbh->rollBack();
    }
}
?>