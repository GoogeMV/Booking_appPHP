<?php
/**
 * Comprehensive Activity Logging System
 * Writes to the shared activity_log table:
 *   (id, uid, role, operation, details, timestamp, sql_query,
 *    entity_type, entity_id, ip_address, user_agent, session_id, severity, status)
 * SELECT helpers alias operation AS action and timestamp AS created_at so
 * existing display code keeps working.
 */

require_once __DIR__ . '/database.php';

class ActivityLogger {
    private $db;
    private $batch_logs = [];
    private $max_batch_size = 50;

    public function __construct($database_connection) {
        $this->db = $database_connection;
        $this->createActivityTable();
    }

    /**
     * Create activity log table if it doesn't exist (matches schema_updates.sql)
     */
    private function createActivityTable() {
        $sql = "CREATE TABLE IF NOT EXISTS activity_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            uid INT DEFAULT NULL,
            role VARCHAR(50) DEFAULT NULL,
            operation VARCHAR(100) NOT NULL,
            details TEXT DEFAULT NULL,
            timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sql_query TEXT DEFAULT NULL,
            entity_type VARCHAR(50) DEFAULT NULL,
            entity_id INT DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent TEXT DEFAULT NULL,
            session_id VARCHAR(255) DEFAULT NULL,
            severity ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'LOW',
            status ENUM('SUCCESS', 'FAILED', 'PENDING') NOT NULL DEFAULT 'SUCCESS',
            INDEX idx_uid (uid),
            INDEX idx_operation (operation),
            INDEX idx_timestamp (timestamp),
            FOREIGN KEY (uid) REFERENCES user_acc(uid) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

        try {
            $this->db->exec($sql);
        } catch (PDOException $e) {
            error_log("Failed to create activity_log table: " . $e->getMessage());
        }
    }

    /**
     * Log an activity
     */
    public function log($user_id, $action, $details = '', $entity_type = null, $entity_id = null, $severity = 'LOW', $status = 'SUCCESS') {
        $log_entry = [
            'uid' => $user_id,
            'role' => $_SESSION['user_role'] ?? null,
            'operation' => $action,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'details' => $details,
            'ip_address' => $this->getClientIP(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'session_id' => session_id(),
            'severity' => $severity,
            'status' => $status
        ];

        // Add to batch or log immediately
        if ($this->shouldBatchLog($action)) {
            $this->addToBatch($log_entry);
        } else {
            $this->logImmediate($log_entry);
        }
    }

    /**
     * Log activity immediately
     */
    private function logImmediate($log_entry) {
        try {
            $sql = "INSERT INTO activity_log
                    (uid, role, operation, entity_type, entity_id, details, ip_address, user_agent, session_id, severity, status, timestamp)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                $log_entry['uid'],
                $log_entry['role'],
                $log_entry['operation'],
                $log_entry['entity_type'],
                $log_entry['entity_id'],
                $log_entry['details'],
                $log_entry['ip_address'],
                $log_entry['user_agent'],
                $log_entry['session_id'],
                $log_entry['severity'],
                $log_entry['status']
            ]);
        } catch (PDOException $e) {
            error_log("Activity logging failed: " . $e->getMessage());
        }
    }

    /**
     * Add to batch logging
     */
    private function addToBatch($log_entry) {
        $this->batch_logs[] = $log_entry;

        if (count($this->batch_logs) >= $this->max_batch_size) {
            $this->flushBatch();
        }
    }

    /**
     * Flush batch logs
     */
    public function flushBatch() {
        if (empty($this->batch_logs)) {
            return;
        }

        try {
            $sql = "INSERT INTO activity_log
                    (uid, role, operation, entity_type, entity_id, details, ip_address, user_agent, session_id, severity, status, timestamp)
                    VALUES ";

            $values = [];
            $params = [];

            foreach ($this->batch_logs as $log) {
                $values[] = "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                $params = array_merge($params, [
                    $log['uid'],
                    $log['role'],
                    $log['operation'],
                    $log['entity_type'],
                    $log['entity_id'],
                    $log['details'],
                    $log['ip_address'],
                    $log['user_agent'],
                    $log['session_id'],
                    $log['severity'],
                    $log['status']
                ]);
            }

            $sql .= implode(', ', $values);

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);

            $this->batch_logs = [];
        } catch (PDOException $e) {
            error_log("Batch activity logging failed: " . $e->getMessage());
        }
    }

    /**
     * Get user activities
     */
    public function getUserActivities($user_id, $limit = 50, $offset = 0, $filters = []) {
        $sql = "SELECT *, operation AS action, timestamp AS created_at FROM activity_log WHERE uid = ?";
        $params = [$user_id];

        // Apply filters
        if (!empty($filters['action'])) {
            $sql .= " AND operation LIKE ?";
            $params[] = '%' . $filters['action'] . '%';
        }

        if (!empty($filters['entity_type'])) {
            $sql .= " AND entity_type = ?";
            $params[] = $filters['entity_type'];
        }

        if (!empty($filters['severity'])) {
            $sql .= " AND severity = ?";
            $params[] = $filters['severity'];
        }

        if (!empty($filters['date_from'])) {
            $sql .= " AND timestamp >= ?";
            $params[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $sql .= " AND timestamp <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        $sql .= " ORDER BY timestamp DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Failed to fetch user activities: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get system activities (admin only)
     */
    public function getSystemActivities($limit = 100, $offset = 0, $filters = []) {
        $sql = "SELECT al.*, al.operation AS action, al.timestamp AS created_at, u.name AS username, u.email
                FROM activity_log al
                LEFT JOIN user_acc u ON al.uid = u.uid
                WHERE 1=1";
        $params = [];

        // Apply filters
        if (!empty($filters['user_id'])) {
            $sql .= " AND al.uid = ?";
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['action'])) {
            $sql .= " AND al.operation LIKE ?";
            $params[] = '%' . $filters['action'] . '%';
        }

        if (!empty($filters['entity_type'])) {
            $sql .= " AND al.entity_type = ?";
            $params[] = $filters['entity_type'];
        }

        if (!empty($filters['severity'])) {
            $sql .= " AND al.severity = ?";
            $params[] = $filters['severity'];
        }

        if (!empty($filters['status'])) {
            $sql .= " AND al.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['date_from'])) {
            $sql .= " AND al.timestamp >= ?";
            $params[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $sql .= " AND al.timestamp <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        if (!empty($filters['ip_address'])) {
            $sql .= " AND al.ip_address = ?";
            $params[] = $filters['ip_address'];
        }

        $sql .= " ORDER BY al.timestamp DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Failed to fetch system activities: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get activity statistics
     */
    public function getActivityStats($user_id = null, $days = 30) {
        $date_from = date('Y-m-d', strtotime("-$days days"));

        $sql = "SELECT
                    COUNT(*) as total_activities,
                    COUNT(DISTINCT DATE(timestamp)) as active_days,
                    COUNT(CASE WHEN severity = 'HIGH' OR severity = 'CRITICAL' THEN 1 END) as high_severity_activities,
                    COUNT(CASE WHEN status = 'FAILED' THEN 1 END) as failed_activities
                FROM activity_log
                WHERE timestamp >= ?";

        $params = [$date_from];

        if ($user_id) {
            $sql .= " AND uid = ?";
            $params[] = $user_id;
        }

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Failed to fetch activity stats: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get activity trends
     */
    public function getActivityTrends($days = 30, $user_id = null) {
        $date_from = date('Y-m-d', strtotime("-$days days"));

        $sql = "SELECT
                    DATE(timestamp) as date,
                    COUNT(*) as count,
                    COUNT(CASE WHEN status = 'FAILED' THEN 1 END) as failed_count
                FROM activity_log
                WHERE timestamp >= ?";

        $params = [$date_from];

        if ($user_id) {
            $sql .= " AND uid = ?";
            $params[] = $user_id;
        }

        $sql .= " GROUP BY DATE(timestamp) ORDER BY date";

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Failed to fetch activity trends: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get top actions
     */
    public function getTopActions($limit = 10, $user_id = null, $days = 30) {
        $date_from = date('Y-m-d', strtotime("-$days days"));

        $sql = "SELECT
                    operation AS action,
                    COUNT(*) as count,
                    COUNT(CASE WHEN status = 'FAILED' THEN 1 END) as failed_count
                FROM activity_log
                WHERE timestamp >= ?";

        $params = [$date_from];

        if ($user_id) {
            $sql .= " AND uid = ?";
            $params[] = $user_id;
        }

        $sql .= " GROUP BY operation ORDER BY count DESC LIMIT ?";
        $params[] = $limit;

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Failed to fetch top actions: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Clean old activities
     */
    public function cleanOldActivities($days = 90) {
        $date_cutoff = date('Y-m-d', strtotime("-$days days"));

        try {
            $sql = "DELETE FROM activity_log WHERE timestamp < ?";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$date_cutoff]);

            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log("Failed to clean old activities: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Get suspicious activities
     */
    public function getSuspiciousActivities($limit = 50) {
        $sql = "SELECT al.*, al.operation AS action, al.timestamp AS created_at, u.name AS username, u.email,
                    COUNT(*) OVER (PARTITION BY al.ip_address) as ip_activity_count,
                    COUNT(*) OVER (PARTITION BY al.uid, DATE(al.timestamp)) as daily_user_activity
                FROM activity_log al
                LEFT JOIN user_acc u ON al.uid = u.uid
                WHERE al.severity IN ('HIGH', 'CRITICAL')
                   OR al.status = 'FAILED'
                   OR al.timestamp >= DATE_SUB(NOW(), INTERVAL 1 DAY)
                ORDER BY al.timestamp DESC
                LIMIT ?";

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Failed to fetch suspicious activities: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Log authentication events
     */
    public function logAuth($user_id, $action, $success = true, $details = '') {
        $severity = $success ? 'LOW' : 'MEDIUM';
        $status = $success ? 'SUCCESS' : 'FAILED';

        // Enhance details with additional info
        $enhanced_details = $details;
        if (!$success) {
            $enhanced_details .= " | IP: " . $this->getClientIP();
        }

        $this->log($user_id, $action, $enhanced_details, 'auth', null, $severity, $status);
    }

    /**
     * Log data operations
     */
    public function logDataOperation($user_id, $operation, $entity_type, $entity_id = null, $details = '') {
        $severity = in_array($operation, ['delete', 'export']) ? 'MEDIUM' : 'LOW';
        $this->log($user_id, $operation, $details, $entity_type, $entity_id, $severity);
    }

    /**
     * Log financial operations
     */
    public function logFinancialOperation($user_id, $operation, $amount, $entity_id = null, $details = '') {
        $severity = $amount > 1000 ? 'HIGH' : 'MEDIUM';
        $enhanced_details = "Amount: $amount | $details";
        $this->log($user_id, $operation, $enhanced_details, 'financial', $entity_id, $severity);
    }

    /**
     * Get client IP address
     */
    private function getClientIP() {
        $headers = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                $ip = trim($ips[0]);

                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    /**
     * Check if action should be batched
     */
    private function shouldBatchLog($action) {
        $batch_actions = ['page_view', 'search', 'click', 'hover'];
        return in_array($action, $batch_actions);
    }

    /**
     * Export activities to CSV
     */
    public function exportToCSV($filters = [], $filename = null) {
        $filename = $filename ?: 'activity_log_' . date('Y-m-d_H-i-s') . '.csv';

        $activities = $this->getSystemActivities(10000, 0, $filters);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $output = fopen('php://output', 'w');

        // Add BOM for UTF-8
        fputs($output, "\xEF\xBB\xBF");

        // Headers
        $headers = [
            'ID', 'User ID', 'Username', 'Action', 'Entity Type', 'Entity ID',
            'Details', 'IP Address', 'User Agent', 'Session ID', 'Severity',
            'Status', 'Created At'
        ];
        fputcsv($output, $headers);

        // Data
        foreach ($activities as $activity) {
            fputcsv($output, [
                $activity['id'],
                $activity['uid'],
                $activity['username'] ?? 'N/A',
                $activity['action'],
                $activity['entity_type'],
                $activity['entity_id'],
                $activity['details'],
                $activity['ip_address'],
                substr($activity['user_agent'] ?? '', 0, 100), // Truncate user agent
                $activity['session_id'],
                $activity['severity'],
                $activity['status'],
                $activity['created_at']
            ]);
        }

        fclose($output);
    }

    /**
     * Destructor - flush any remaining batch logs
     */
    public function __destruct() {
        $this->flushBatch();
    }
}

// Global activity logger instance
$activity_logger = null;

/**
 * Get activity logger instance
 */
function getActivityLogger() {
    global $activity_logger;

    if ($activity_logger === null) {
        $database = new Database();
        $activity_logger = new ActivityLogger($database->getConnection());
    }

    return $activity_logger;
}

/**
 * Enhanced global activity logging function
 */
function logActivity($user_id, $action, $details = '', $entity_type = null, $entity_id = null, $severity = 'LOW') {
    try {
        $logger = getActivityLogger();
        $logger->log($user_id, $action, $details, $entity_type, $entity_id, $severity);
    } catch (Exception $e) {
        error_log("Activity logging failed: " . $e->getMessage());
    }
}

/**
 * Log authentication events
 */
function logAuthActivity($user_id, $action, $success = true, $details = '') {
    try {
        $logger = getActivityLogger();
        $logger->logAuth($user_id, $action, $success, $details);
    } catch (Exception $e) {
        error_log("Auth activity logging failed: " . $e->getMessage());
    }
}

/**
 * Log data operations
 */
function logDataActivity($user_id, $operation, $entity_type, $entity_id = null, $details = '') {
    try {
        $logger = getActivityLogger();
        $logger->logDataOperation($user_id, $operation, $entity_type, $entity_id, $details);
    } catch (Exception $e) {
        error_log("Data activity logging failed: " . $e->getMessage());
    }
}

/**
 * Log financial operations
 */
function logFinancialActivity($user_id, $operation, $amount, $entity_id = null, $details = '') {
    try {
        $logger = getActivityLogger();
        $logger->logFinancialOperation($user_id, $operation, $amount, $entity_id, $details);
    } catch (Exception $e) {
        error_log("Financial activity logging failed: " . $e->getMessage());
    }
}
?>
