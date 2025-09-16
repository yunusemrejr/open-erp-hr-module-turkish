<?php
/**
 * ERP Integration Manager
 * Defines standard interfaces and data contracts for module communication
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/EventManager.php';
require_once __DIR__ . '/db.php';

class IntegrationManager {
    private static $instance = null;
    private $config;
    private $logger;
    private $eventManager;
    private $dbManager;
    
    // Integration schema version
    const SCHEMA_VERSION = '1.0';
    
    // Supported integration methods
    const INTEGRATION_METHODS = [
        'api' => 'RESTful API',
        'webhook' => 'Webhook notifications',
        'event' => 'Event-driven communication',
        'database' => 'Direct database access',
        'queue' => 'Message queue'
    ];
    
    private function __construct() {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->eventManager = EventManager::getInstance();
        $this->dbManager = DatabaseManager::getInstance();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Get module integration capabilities
     */
    public function getModuleCapabilities() {
        return [
            'module_name' => 'hr',
            'module_version' => '1.0.0',
            'schema_version' => self::SCHEMA_VERSION,
            'supported_methods' => self::INTEGRATION_METHODS,
            'api_version' => 'v1',
            'endpoints' => $this->getApiEndpoints(),
            'events' => $this->getSupportedEvents(),
            'data_models' => $this->getDataModels(),
            'integrations' => $this->getAvailableIntegrations(),
            'requirements' => $this->getIntegrationRequirements()
        ];
    }
    
    /**
     * Get available API endpoints
     */
    private function getApiEndpoints() {
        return [
            'base_url' => $this->config->get('API_BASE_URL', '/api/v1'),
            'endpoints' => [
                'employees' => [
                    'path' => '/employees',
                    'methods' => ['GET', 'POST', 'PUT', 'DELETE'],
                    'description' => 'Employee management',
                    'pagination' => true,
                    'filtering' => ['department_id', 'status', 'search']
                ],
                'departments' => [
                    'path' => '/departments',
                    'methods' => ['GET', 'POST', 'PUT', 'DELETE'],
                    'description' => 'Department management',
                    'pagination' => true,
                    'filtering' => ['manager_id', 'status']
                ],
                'positions' => [
                    'path' => '/positions',
                    'methods' => ['GET', 'POST', 'PUT', 'DELETE'],
                    'description' => 'Position/job title management',
                    'pagination' => true,
                    'filtering' => ['department_id', 'level']
                ],
                'leaves' => [
                    'path' => '/leaves',
                    'methods' => ['GET', 'POST', 'PUT'],
                    'description' => 'Leave request management',
                    'pagination' => true,
                    'filtering' => ['employee_id', 'status', 'type', 'date_range']
                ],
                'contacts' => [
                    'path' => '/contacts',
                    'methods' => ['GET', 'POST', 'PUT', 'DELETE'],
                    'description' => 'Employee contact information',
                    'pagination' => true,
                    'filtering' => ['employee_id']
                ]
            ]
        ];
    }
    
    /**
     * Get supported events for integration
     */
    private function getSupportedEvents() {
        return [
            'employee' => [
                'employee.created' => [
                    'description' => 'Triggered when a new employee is created',
                    'data' => ['employee_id', 'employee_data'],
                    'integrations' => ['payroll', 'access_control', 'asset_management']
                ],
                'employee.updated' => [
                    'description' => 'Triggered when employee data is updated',
                    'data' => ['employee_id', 'changes', 'previous_data'],
                    'integrations' => ['payroll', 'access_control']
                ],
                'employee.deleted' => [
                    'description' => 'Triggered when an employee is deactivated/deleted',
                    'data' => ['employee_id', 'deletion_reason'],
                    'integrations' => ['payroll', 'access_control', 'asset_management']
                ],
                'employee.position_changed' => [
                    'description' => 'Triggered when employee position/department changes',
                    'data' => ['employee_id', 'old_position', 'new_position'],
                    'integrations' => ['payroll', 'access_control']
                ]
            ],
            'leave' => [
                'leave.requested' => [
                    'description' => 'Triggered when leave is requested',
                    'data' => ['leave_id', 'employee_id', 'leave_data'],
                    'integrations' => ['payroll', 'project_management']
                ],
                'leave.approved' => [
                    'description' => 'Triggered when leave is approved',
                    'data' => ['leave_id', 'employee_id', 'approved_by'],
                    'integrations' => ['payroll', 'project_management', 'calendar']
                ],
                'leave.rejected' => [
                    'description' => 'Triggered when leave is rejected',
                    'data' => ['leave_id', 'employee_id', 'rejection_reason'],
                    'integrations' => ['notification_system']
                ]
            ],
            'department' => [
                'department.created' => [
                    'description' => 'Triggered when a new department is created',
                    'data' => ['department_id', 'department_data'],
                    'integrations' => ['budget_management', 'access_control']
                ],
                'department.budget_updated' => [
                    'description' => 'Triggered when department budget changes',
                    'data' => ['department_id', 'old_budget', 'new_budget'],
                    'integrations' => ['finance', 'budget_management']
                ]
            ]
        ];
    }
    
    /**
     * Get data models for integration
     */
    private function getDataModels() {
        return [
            'employee' => [
                'table' => 'personel',
                'primary_key' => 'personelid',
                'fields' => [
                    'personelid' => ['type' => 'integer', 'required' => true, 'auto_increment' => true],
                    'ad' => ['type' => 'string', 'required' => true, 'max_length' => 100],
                    'soyad' => ['type' => 'string', 'required' => true, 'max_length' => 100],
                    'departman_id' => ['type' => 'integer', 'required' => true, 'foreign_key' => 'departman.id'],
                    'pozisyon_id' => ['type' => 'integer', 'foreign_key' => 'pozisyon.id'],
                    'tc_kimlik' => ['type' => 'string', 'unique' => true, 'max_length' => 11],
                    'cinsiyet' => ['type' => 'enum', 'values' => ['Erkek', 'Kadın']],
                    'dogum_tarihi' => ['type' => 'date'],
                    'medeni_durum' => ['type' => 'enum', 'values' => ['Bekar', 'Evli', 'Boşanmış', 'Dul']],
                    'kan_grubu' => ['type' => 'string', 'max_length' => 10],
                    'status' => ['type' => 'enum', 'values' => ['active', 'inactive', 'terminated', 'deleted']],
                    'ise_baslama_tarihi' => ['type' => 'date']
                ],
                'relationships' => [
                    'department' => ['type' => 'belongs_to', 'foreign_key' => 'departman_id'],
                    'position' => ['type' => 'belongs_to', 'foreign_key' => 'pozisyon_id'],
                    'contact' => ['type' => 'has_one', 'table' => 'iletisim'],
                    'leaves' => ['type' => 'has_many', 'table' => 'izinler']
                ]
            ],
            'department' => [
                'table' => 'departman',
                'primary_key' => 'id',
                'fields' => [
                    'id' => ['type' => 'integer', 'required' => true, 'auto_increment' => true],
                    'ad' => ['type' => 'string', 'required' => true, 'max_length' => 100],
                    'aciklama' => ['type' => 'text'],
                    'manager_id' => ['type' => 'integer', 'foreign_key' => 'personel.personelid'],
                    'butce' => ['type' => 'decimal', 'precision' => 15, 'scale' => 2],
                    'status' => ['type' => 'enum', 'values' => ['active', 'inactive']]
                ],
                'relationships' => [
                    'manager' => ['type' => 'belongs_to', 'foreign_key' => 'manager_id'],
                    'employees' => ['type' => 'has_many', 'table' => 'personel']
                ]
            ],
            'leave' => [
                'table' => 'izinler',
                'primary_key' => 'id',
                'fields' => [
                    'id' => ['type' => 'integer', 'required' => true, 'auto_increment' => true],
                    'personelid' => ['type' => 'integer', 'required' => true, 'foreign_key' => 'personel.personelid'],
                    'izin_turu' => ['type' => 'enum', 'values' => ['Yıllık', 'Hastalık', 'Doğum', 'Babalar', 'Mazeret']],
                    'baslangic_tarihi' => ['type' => 'date', 'required' => true],
                    'bitis_tarihi' => ['type' => 'date', 'required' => true],
                    'gun_sayisi' => ['type' => 'integer', 'required' => true],
                    'aciklama' => ['type' => 'text'],
                    'durum' => ['type' => 'enum', 'values' => ['bekliyor', 'onaylandi', 'reddedildi']],
                    'onaylayan' => ['type' => 'integer', 'foreign_key' => 'personel.personelid']
                ],
                'relationships' => [
                    'employee' => ['type' => 'belongs_to', 'foreign_key' => 'personelid'],
                    'approver' => ['type' => 'belongs_to', 'foreign_key' => 'onaylayan']
                ]
            ]
        ];
    }
    
    /**
     * Get available integrations with other ERP modules
     */
    private function getAvailableIntegrations() {
        return [
            'payroll' => [
                'description' => 'Integration with payroll system',
                'data_shared' => ['employee_data', 'leave_data', 'position_changes'],
                'events_sent' => ['employee.created', 'employee.updated', 'leave.approved'],
                'events_received' => ['payroll.processed', 'salary.updated'],
                'api_endpoints' => ['/employees/{id}/payroll'],
                'required_fields' => ['employee_id', 'salary_info', 'tax_info']
            ],
            'finance' => [
                'description' => 'Integration with finance module',
                'data_shared' => ['department_budgets', 'cost_centers', 'employee_costs'],
                'events_sent' => ['department.budget_updated', 'employee.cost_changed'],
                'events_received' => ['budget.allocated', 'expense.approved'],
                'api_endpoints' => ['/departments/{id}/budget', '/employees/{id}/costs'],
                'required_fields' => ['cost_center', 'budget_amount']
            ],
            'asset_management' => [
                'description' => 'Integration with asset management system',
                'data_shared' => ['employee_assignments', 'asset_allocation'],
                'events_sent' => ['employee.created', 'employee.deleted', 'employee.department_changed'],
                'events_received' => ['asset.assigned', 'asset.returned'],
                'api_endpoints' => ['/employees/{id}/assets'],
                'required_fields' => ['employee_id', 'asset_id', 'assignment_date']
            ],
            'access_control' => [
                'description' => 'Integration with access control/security system',
                'data_shared' => ['employee_permissions', 'department_access'],
                'events_sent' => ['employee.created', 'employee.updated', 'employee.deleted'],
                'events_received' => ['access.granted', 'access.revoked'],
                'api_endpoints' => ['/employees/{id}/permissions'],
                'required_fields' => ['employee_id', 'access_level', 'departments']
            ],
            'project_management' => [
                'description' => 'Integration with project management system',
                'data_shared' => ['employee_availability', 'team_assignments'],
                'events_sent' => ['leave.approved', 'employee.position_changed'],
                'events_received' => ['project.assigned', 'task.completed'],
                'api_endpoints' => ['/employees/{id}/availability', '/departments/{id}/projects'],
                'required_fields' => ['employee_id', 'availability_status']
            ]
        ];
    }
    
    /**
     * Get integration requirements
     */
    private function getIntegrationRequirements() {
        return [
            'authentication' => [
                'methods' => ['api_key', 'oauth2', 'jwt'],
                'required' => true,
                'description' => 'Authentication is required for all API access'
            ],
            'rate_limiting' => [
                'default_limit' => 1000,
                'window' => 3600,
                'description' => 'Rate limiting applies to all API endpoints'
            ],
            'data_format' => [
                'request' => 'application/json',
                'response' => 'application/json',
                'encoding' => 'UTF-8'
            ],
            'error_handling' => [
                'format' => 'standard_http_codes',
                'details' => 'JSON error responses with details'
            ],
            'versioning' => [
                'strategy' => 'url_path',
                'current_version' => 'v1',
                'backwards_compatibility' => true
            ]
        ];
    }
    
    /**
     * Register integration with another ERP module
     */
    public function registerIntegration($moduleName, $integrationConfig) {
        try {
            $config = [
                'module_name' => $moduleName,
                'integration_type' => $integrationConfig['type'] ?? 'api',
                'endpoint_url' => $integrationConfig['endpoint_url'] ?? null,
                'api_key' => $integrationConfig['api_key'] ?? null,
                'webhook_url' => $integrationConfig['webhook_url'] ?? null,
                'shared_events' => json_encode($integrationConfig['events'] ?? []),
                'data_mapping' => json_encode($integrationConfig['data_mapping'] ?? []),
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s')
            ];
            
            $this->dbManager->executeQuery(
                'INSERT INTO module_integrations (module_name, integration_type, endpoint_url, api_key, webhook_url, shared_events, data_mapping, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_values($config),
                'main'
            );
            
            // Register webhook if provided
            if (!empty($integrationConfig['webhook_url'])) {
                $this->eventManager->registerWebhook(
                    $integrationConfig['webhook_url'],
                    $integrationConfig['events'] ?? ['*'],
                    $integrationConfig['webhook_secret'] ?? null,
                    "Integration webhook for $moduleName"
                );
            }
            
            $this->logger->info('Module integration registered', [
                'module' => $moduleName,
                'type' => $integrationConfig['type'] ?? 'api'
            ]);
            
            // Trigger integration registered event
            $this->eventManager->emit('integration.registered', [
                'module_name' => $moduleName,
                'integration_config' => $config
            ]);
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to register integration', [
                'module' => $moduleName,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Get registered integrations
     */
    public function getRegisteredIntegrations() {
        try {
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM module_integrations WHERE status = "active"',
                [],
                'main'
            );
            
            $integrations = $stmt->fetchAll();
            
            foreach ($integrations as &$integration) {
                $integration['shared_events'] = json_decode($integration['shared_events'], true);
                $integration['data_mapping'] = json_decode($integration['data_mapping'], true);
            }
            
            return $integrations;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get registered integrations', ['error' => $e->getMessage()]);
            return [];
        }
    }
    
    /**
     * Test integration connectivity
     */
    public function testIntegration($moduleName) {
        try {
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM module_integrations WHERE module_name = ? AND status = "active"',
                [$moduleName],
                'main'
            );
            
            $integration = $stmt->fetch();
            
            if (!$integration) {
                return ['success' => false, 'message' => 'Integration not found'];
            }
            
            $result = ['success' => false, 'tests' => []];
            
            // Test API endpoint if available
            if ($integration['endpoint_url']) {
                $apiTest = $this->testApiEndpoint($integration['endpoint_url'], $integration['api_key']);
                $result['tests']['api'] = $apiTest;
                if ($apiTest['success']) $result['success'] = true;
            }
            
            // Test webhook if available
            if ($integration['webhook_url']) {
                $webhookTest = $this->testWebhookEndpoint($integration['webhook_url']);
                $result['tests']['webhook'] = $webhookTest;
                if ($webhookTest['success']) $result['success'] = true;
            }
            
            return $result;
            
        } catch (Exception $e) {
            $this->logger->error('Integration test failed', [
                'module' => $moduleName,
                'error' => $e->getMessage()
            ]);
            return ['success' => false, 'message' => 'Test failed: ' . $e->getMessage()];
        }
    }
    
    /**
     * Test API endpoint connectivity
     */
    private function testApiEndpoint($url, $apiKey = null) {
        $headers = ['Content-Type: application/json'];
        if ($apiKey) {
            $headers[] = 'X-API-Key: ' . $apiKey;
        }
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url . '/health',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            return ['success' => false, 'message' => 'Connection error: ' . $error];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'message' => 'API endpoint accessible', 'response_code' => $httpCode];
        } else {
            return ['success' => false, 'message' => 'HTTP error: ' . $httpCode, 'response_code' => $httpCode];
        }
    }
    
    /**
     * Test webhook endpoint
     */
    private function testWebhookEndpoint($url) {
        $testData = [
            'event_type' => 'integration.test',
            'source_module' => 'hr',
            'data' => ['test' => true],
            'timestamp' => date('c')
        ];
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($testData),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            return ['success' => false, 'message' => 'Webhook connection error: ' . $error];
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'message' => 'Webhook endpoint accessible', 'response_code' => $httpCode];
        } else {
            return ['success' => false, 'message' => 'Webhook HTTP error: ' . $httpCode, 'response_code' => $httpCode];
        }
    }
    
    /**
     * Generate integration documentation
     */
    public function generateIntegrationDocs($format = 'json') {
        $docs = [
            'title' => 'YUNUS ERP HR Module Integration Guide',
            'version' => self::SCHEMA_VERSION,
            'module' => 'hr',
            'generated_at' => date('c'),
            'capabilities' => $this->getModuleCapabilities(),
            'integration_examples' => $this->getIntegrationExamples()
        ];
        
        switch ($format) {
            case 'json':
                return json_encode($docs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            
            case 'yaml':
                // Would need YAML library for full implementation
                return "# YUNUS ERP HR Module Integration Guide\n" . 
                       "# Generated at: " . date('c') . "\n\n" .
                       "version: " . self::SCHEMA_VERSION . "\n" .
                       "module: hr\n";
            
            default:
                return $docs;
        }
    }
    
    /**
     * Get integration examples
     */
    private function getIntegrationExamples() {
        return [
            'api_usage' => [
                'get_employees' => [
                    'method' => 'GET',
                    'url' => '/api/v1/employees',
                    'headers' => ['X-API-Key: your_api_key'],
                    'query_params' => ['page' => 1, 'limit' => 20, 'department_id' => 5]
                ],
                'create_employee' => [
                    'method' => 'POST',
                    'url' => '/api/v1/employees',
                    'headers' => ['X-API-Key: your_api_key', 'Content-Type: application/json'],
                    'body' => [
                        'ad' => 'John',
                        'soyad' => 'Doe',
                        'departman_id' => 5,
                        'email' => 'john.doe@company.com'
                    ]
                ]
            ],
            'webhook_registration' => [
                'url' => 'https://your-system.com/webhooks/hr',
                'events' => ['employee.created', 'employee.updated', 'leave.approved'],
                'secret' => 'your_webhook_secret'
            ],
            'event_handling' => [
                'employee_created' => [
                    'event_type' => 'employee.created',
                    'source_module' => 'hr',
                    'data' => [
                        'employee_id' => 123,
                        'data' => [
                            'ad' => 'John',
                            'soyad' => 'Doe',
                            'departman_id' => 5
                        ]
                    ]
                ]
            ]
        ];
    }
}

?> 