<?php
/**
 * Bootstrap for ksf_fa_downloader tests
 */

if (!defined('TB_PREF')) define('TB_PREF', 'fa_');
if (!defined('TB_DB')) define('TB_DB', 'fa_company_db');

// Use FAMock
require_once __DIR__ . '/../vendor/ksfraser/famock/php/FAMock.php';

// Mock $db
class MockDB {
    public $insert_id = 0;
    private $nextInsertId = 1;
    
    public function query($sql) {
        if (stripos($sql, 'INSERT') !== false) {
            $this->insert_id = $this->nextInsertId++;
        }
        $result = new stdClass();
        $result->_sql = $sql;
        return $result;
    }
    
    public function num_rows($result) { return 0; }
    public function fetch($result) { return null; }
}

global $db;
$db = new MockDB();
