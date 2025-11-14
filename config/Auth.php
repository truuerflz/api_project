<?php
class Auth {
    private $conn;
    private $table_name = "api_keys";

    public function __construct($db) {
        $this->conn = $db;
    }

    public function validateApiKey($api_key) {
        if (empty($api_key)) {
            return false;
        }

        $query = "SELECT id, user_id, is_active 
                  FROM " . $this->table_name . " 
                  WHERE api_key = :api_key AND is_active = 1";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":api_key", $api_key);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }
}
?>