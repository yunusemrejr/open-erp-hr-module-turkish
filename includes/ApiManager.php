<?php
/**
 * ERP Integration API Manager
 * Provides RESTful APIs for HR functions to integrate with other ERP modules
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/db.php';

class ApiManager {
    private static $instance = null;
    private $config;
    private $security;
    private $logger;
    private $dbManager;
    private $allowedMethods = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH'];
    private $apiVersion = 'v1';
    
    private function __construct() {
        $this->config = Config::getInstance();
        $this->security = Security::getInstance();
        $this->logger = Logger::getInstance();
        $this->dbManager = DatabaseManager::getInstance();
        
        // Set CORS headers for API access
        $this->setCorsHeaders();
    }
    
    /**
     * Validate date field format
     */
    private function validateDateField($dateValue, $fieldName) {
        if (empty($dateValue) || $dateValue === '') {
            return null;
        }
        
        // Check if it's a valid date format (YYYY-MM-DD)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateValue)) {
            $date = DateTime::createFromFormat('Y-m-d', $dateValue);
            if ($date && $date->format('Y-m-d') === $dateValue) {
                return $dateValue;
            }
        }
        
        // If invalid format, throw exception
        throw new Exception("Invalid date format for field '$fieldName': '$dateValue'. Expected format: YYYY-MM-DD");
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Set CORS headers for cross-origin API access
     */
    private function setCorsHeaders() {
        if (!headers_sent()) {
            $allowedOrigins = $this->config->getArray('API_CORS_ORIGINS', ['https://erp.it-YUNUSERPHR.com']);
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            
            // Only allow specific origins, not wildcard
            if (in_array($origin, $allowedOrigins)) {
                header("Access-Control-Allow-Origin: $origin");
            }
            
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key, X-Requested-With');
            header('Access-Control-Allow-Credentials: false'); // Changed to false for security
            header('Access-Control-Max-Age: 86400'); // 24 hours
        }
    }
    
    /**
     * Handle API requests
     */
    public function handleRequest() {
        try {
            // Handle preflight OPTIONS request
            if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
                http_response_code(200);
                exit;
            }
            
            // Validate API is enabled
            if (!$this->config->getBool('API_ENABLED', true)) {
                return $this->errorResponse('API is disabled', 503);
            }
            
            // Parse request
            $request = $this->parseRequest();
            
            // Authenticate request
            if (!$this->authenticateRequest($request)) {
                return $this->errorResponse('Authentication failed', 401);
            }
            
            // Rate limiting
            if (!$this->checkRateLimit($request)) {
                return $this->errorResponse('Rate limit exceeded', 429);
            }
            
            // Route request
            $response = $this->routeRequest($request);
            
            // Log API access
            $this->logApiAccess($request, $response);
            
            return $response;
            
        } catch (Exception $e) {
            $this->logger->error('API request failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $_SERVER['REQUEST_URI'] ?? 'unknown'
            ]);
            
            return $this->errorResponse('Internal server error', 500);
        }
    }
    
    /**
     * Parse incoming request
     */
    private function parseRequest() {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        
        // Remove query string and decode
        $path = parse_url($uri, PHP_URL_PATH);
        $path = urldecode($path);
        
        // Remove API base path
        $basePath = '/api/' . $this->apiVersion . '/';
        if (strpos($path, $basePath) === 0) {
            $path = substr($path, strlen($basePath));
        }
        
        // Parse path segments
        $segments = array_filter(explode('/', $path));
        
        // Get request body
        $body = file_get_contents('php://input');
        $data = $body ? json_decode($body, true) : [];
        
        // Merge with POST data if available
        if ($_POST) {
            $data = array_merge($data ?: [], $_POST);
        }
        
        return [
            'method' => $method,
            'path' => $path,
            'segments' => array_values($segments),
            'query' => $_GET,
            'data' => $data,
            'headers' => getallheaders() ?: [],
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ];
    }
    
    /**
     * Authenticate API request
     */
    private function authenticateRequest($request) {
        // Check if authentication is required
        if (!$this->config->getBool('API_AUTH_REQUIRED', true)) {
            return true;
        }
        
        // Check API key
        $apiKey = $request['headers']['X-API-Key'] ?? 
                  $request['headers']['x-api-key'] ?? 
                  $request['query']['api_key'] ?? null;
        
        if ($apiKey) {
            return $this->validateApiKey($apiKey);
        }
        
        // Check session-based authentication
        if (isset($_SESSION['user_id'])) {
            return true;
        }
        
        // Check Bearer token
        $authHeader = $request['headers']['Authorization'] ?? $request['headers']['authorization'] ?? null;
        if ($authHeader && strpos($authHeader, 'Bearer ') === 0) {
            $token = substr($authHeader, 7);
            return $this->validateBearerToken($token);
        }
        
        return false;
    }
    
    /**
     * Validate API key
     */
    private function validateApiKey($apiKey) {
        try {
            // Using consolidated main database for API keys
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM api_keys WHERE api_key = ? AND active = 1 AND (expires_at IS NULL OR expires_at > NOW())',
                [$apiKey],
                'main'
            );
            
            $keyData = $stmt->fetch();
            if ($keyData) {
                // Update last used
                $this->dbManager->executeQuery(
                    'UPDATE api_keys SET last_used_at = NOW(), usage_count = usage_count + 1 WHERE id = ?',
                    [$keyData['id']],
                    'main'
                );
                
                return true;
            }
            
            return false;
            
        } catch (Exception $e) {
            $this->logger->error('API key validation failed', ['error' => $e->getMessage()]);
            return false;
        }
    }
    
    /**
     * Validate Bearer token
     */
    private function validateBearerToken($token) {
        // Implement JWT token validation here
        // For now, return false as it's not implemented
        return false;
    }
    
    /**
     * Check API rate limiting
     */
    private function checkRateLimit($request) {
        $identifier = $request['ip'];
        $maxRequests = $this->config->getInt('API_RATE_LIMIT', 1000);
        $window = 3600; // 1 hour
        
        return $this->security->checkRateLimit($identifier, $maxRequests, $window);
    }
    
    /**
     * Route API request to appropriate handler
     */
    private function routeRequest($request) {
        $segments = $request['segments'];
        $method = $request['method'];
        
        if (empty($segments)) {
            return $this->successResponse(['message' => 'YUNUS ERP HR API v' . $this->apiVersion]);
        }
        
        $resource = $segments[0];
        
        switch ($resource) {
            case 'employees':
                return $this->handleEmployeesApi($request);
            
            case 'departments':
                return $this->handleDepartmentsApi($request);
            
            case 'leaves':
                return $this->handleLeavesApi($request);
            
            case 'positions':
                return $this->handlePositionsApi($request);
            
            case 'contacts':
                return $this->handleContactsApi($request);
            
            case 'health':
                return $this->handleHealthApi($request);
            
            case 'events':
                return $this->handleEventsApi($request);
            
            case 'integration':
                return $this->handleIntegrationApi($request);
            
            default:
                return $this->errorResponse('Resource not found', 404);
        }
    }
    
    /**
     * Handle employees API endpoints
     */
    private function handleEmployeesApi($request) {
        $segments = $request['segments'];
        $method = $request['method'];
        
        switch ($method) {
            case 'GET':
                if (count($segments) === 1) {
                    // GET /employees - List all employees
                    return $this->getEmployees($request);
                } elseif (count($segments) === 2) {
                    // GET /employees/{id} - Get specific employee
                    return $this->getEmployee($segments[1], $request);
                }
                break;
            
            case 'POST':
                if (count($segments) === 1) {
                    // POST /employees - Create new employee
                    return $this->createEmployee($request);
                }
                break;
            
            case 'PUT':
            case 'PATCH':
                if (count($segments) === 2) {
                    // PUT /employees/{id} - Update employee
                    return $this->updateEmployee($segments[1], $request);
                }
                break;
            
            case 'DELETE':
                if (count($segments) === 2) {
                    // DELETE /employees/{id} - Delete employee
                    return $this->deleteEmployee($segments[1], $request);
                }
                break;
        }
        
        return $this->errorResponse('Method not allowed', 405);
    }
    
    /**
     * Get employees list
     */
    private function getEmployees($request) {
        try {
            $query = $request['query'];
            $page = max(1, intval($query['page'] ?? 1));
            $limit = min(100, max(1, intval($query['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;
            
            // Build WHERE clause
            $where = [];
            $params = [];
            
            if (!empty($query['department_id'])) {
                $where[] = 'p.departman_id = ?';
                $params[] = $query['department_id'];
            }
            
            if (!empty($query['status'])) {
                $where[] = 'p.status = ?';
                $params[] = $query['status'];
            }
            
            if (!empty($query['search'])) {
                $where[] = '(p.ad LIKE ? OR p.soyad LIKE ? OR i.kisisel_mail LIKE ? OR i.sirket_mail LIKE ?)';
                $searchTerm = '%' . $query['search'] . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
            
            // Get total count
            $countSql = "SELECT COUNT(*) as total 
                        FROM personel p 
                        LEFT JOIN iletisim i ON p.personelid = i.personelid 
                        $whereClause";
            
            $countStmt = $this->dbManager->executeQuery($countSql, $params);
            $total = $countStmt->fetch()['total'];
            
            // Get employees
            $sql = "SELECT p.*, i.telefon, i.kisisel_mail, i.sirket_mail, i.adres, d.ad as departman_adi
                   FROM personel p
                   LEFT JOIN iletisim i ON p.personelid = i.personelid
                   LEFT JOIN departman d ON p.departman_id = d.id
                   $whereClause
                   ORDER BY p.ad, p.soyad
                   LIMIT ? OFFSET ?";
            
            $params[] = $limit;
            $params[] = $offset;
            
            $stmt = $this->dbManager->executeQuery($sql, $params);
            $employees = $stmt->fetchAll();
            
            return $this->successResponse([
                'data' => $employees,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ]
            ]);
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get employees', ['error' => $e->getMessage()]);
            return $this->errorResponse('Failed to retrieve employees', 500);
        }
    }
    
    /**
     * Get specific employee
     */
    private function getEmployee($id, $request) {
        try {
            $sql = "SELECT p.*, i.telefon, i.kisisel_mail, i.sirket_mail, i.adres, d.ad as departman_adi
                   FROM personel p
                   LEFT JOIN iletisim i ON p.personelid = i.personelid
                   LEFT JOIN departman d ON p.departman_id = d.id
                   WHERE p.personelid = ?";
            
            $stmt = $this->dbManager->executeQuery($sql, [$id]);
            $employee = $stmt->fetch();
            
            if (!$employee) {
                return $this->errorResponse('Employee not found', 404);
            }
            
            return $this->successResponse(['data' => $employee]);
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get employee', ['error' => $e->getMessage(), 'id' => $id]);
            return $this->errorResponse('Failed to retrieve employee', 500);
        }
    }
    
    /**
     * Create new employee
     */
    private function createEmployee($request) {
        try {
            $data = $request['data'];
            
            // Validate required fields
            $required = ['ad', 'soyad', 'departman_id'];
            foreach ($required as $field) {
                if (empty($data[$field])) {
                    return $this->errorResponse("Field '$field' is required", 400);
                }
            }
            
            // Sanitize data
            foreach ($data as $key => $value) {
                $data[$key] = $this->security->sanitizeInput($value);
            }
            
            $this->dbManager->beginTransaction();
            
            // Insert employee
            $employeeSql = "INSERT INTO personel (ad, soyad, departman_id, pozisyon_id, tc_kimlik, cinsiyet, 
                           dogum_tarihi, medeni_durum, kan_grubu, status, ise_baslama_tarihi, freeentry) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            // Validate date fields
            $dogumTarihi = $this->validateDateField($data['dogum_tarihi'] ?? '', 'dogum_tarihi');
            $iseBaslamaTarihi = $this->validateDateField($data['ise_baslama_tarihi'] ?? '', 'ise_baslama_tarihi') ?? date('Y-m-d');
            
            $employeeParams = [
                $data['ad'],
                $data['soyad'],
                $data['departman_id'],
                $data['pozisyon_id'] ?? null,
                $data['tc_kimlik'] ?? null,
                $data['cinsiyet'] ?? null,
                $dogumTarihi,
                $data['medeni_durum'] ?? null,
                $data['kan_grubu'] ?? null,
                $data['status'] ?? 'active',
                $iseBaslamaTarihi,
                json_encode(['created_via_api' => true, 'created_at' => date('c')])
            ];
            
            $this->dbManager->executeQuery($employeeSql, $employeeParams);
            $employeeId = $this->dbManager->getConnection()->lastInsertId();
            
            // Insert contact information if provided
            if (!empty($data['telefon']) || !empty($data['email']) || !empty($data['adres'])) {
                // Get next ID for iletisim table
                $idStmt = $this->dbManager->executeQuery("SELECT COALESCE(MAX(iletisimid), 0) + 1 as next_id FROM iletisim");
                $nextId = $idStmt->fetch()['next_id'];
                
                $contactSql = "INSERT INTO iletisim (iletisimid, personelid, kisisel_cep_no, kisisel_mail) VALUES (?, ?, ?, ?)";
                $contactParams = [
                    $nextId,
                    $employeeId,
                    $data['telefon'] ?? null,
                    $data['email'] ?? null
                ];
                
                $this->dbManager->executeQuery($contactSql, $contactParams);
            }
            
            $this->dbManager->commit();
            
            // Log successful employee creation
            $this->logger->info('Employee created successfully', [
                'employee_id' => $employeeId,
                'data' => array_intersect_key($data, array_flip(['ad', 'soyad', 'sicil_no']))
            ]);
            
            // Trigger employee created event
            $this->triggerEvent('employee.created', [
                'employee_id' => $employeeId,
                'data' => $data
            ]);
            
            return $this->successResponse([
                'message' => 'Employee created successfully',
                'employee_id' => $employeeId
            ], 201);
            
        } catch (Exception $e) {
            $this->dbManager->rollback();
            $this->logger->error('Failed to create employee', ['error' => $e->getMessage(), 'data' => $data]);
            return $this->errorResponse('Failed to create employee', 500);
        }
    }
    
    /**
     * Update employee
     */
    private function updateEmployee($id, $request) {
        try {
            $data = $request['data'];
            
            // Check if employee exists
            $existsStmt = $this->dbManager->executeQuery('SELECT personelid FROM personel WHERE personelid = ?', [$id]);
            if (!$existsStmt->fetch()) {
                return $this->errorResponse('Employee not found', 404);
            }
            
            // Sanitize data
            foreach ($data as $key => $value) {
                $data[$key] = $this->security->sanitizeInput($value);
            }
            
            $this->dbManager->beginTransaction();
            
            // Update employee
            $updateFields = [];
            $updateParams = [];
            
            $allowedFields = ['ad', 'soyad', 'departman_id', 'pozisyon_id', 'tc_kimlik', 'cinsiyet', 
                             'dogum_tarihi', 'medeni_durum', 'kan_grubu', 'status', 'ise_baslama_tarihi'];
            
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updateFields[] = "$field = ?";
                    
                    // Validate date fields
                    if ($field === 'dogum_tarihi') {
                        $updateParams[] = $this->validateDateField($data[$field], 'dogum_tarihi');
                    } elseif ($field === 'ise_baslama_tarihi') {
                        $updateParams[] = $this->validateDateField($data[$field], 'ise_baslama_tarihi');
                    } else {
                        $updateParams[] = $data[$field];
                    }
                }
            }
            
            if (!empty($updateFields)) {
                $updateParams[] = $id;
                $updateSql = "UPDATE personel SET " . implode(', ', $updateFields) . " WHERE personelid = ?";
                $this->dbManager->executeQuery($updateSql, $updateParams);
            }
            
            // Update contact information
            $contactFields = ['telefon', 'email'];
            $contactData = array_filter($data, function($key) use ($contactFields) {
                return in_array($key, $contactFields);
            }, ARRAY_FILTER_USE_KEY);
            
            if (!empty($contactData)) {
                // Check if contact record exists
                $contactStmt = $this->dbManager->executeQuery('SELECT personelid FROM iletisim WHERE personelid = ?', [$id]);
                
                if ($contactStmt->fetch()) {
                    // Update existing contact
                    $contactUpdateFields = [];
                    $contactUpdateParams = [];
                    
                    foreach ($contactData as $field => $value) {
                        // Map API field names to database field names
                        $dbField = ($field === 'telefon') ? 'kisisel_cep_no' : 
                                  (($field === 'email') ? 'kisisel_mail' : $field);
                        $contactUpdateFields[] = "$dbField = ?";
                        $contactUpdateParams[] = $value;
                    }
                    
                    $contactUpdateParams[] = $id;
                    $contactUpdateSql = "UPDATE iletisim SET " . implode(', ', $contactUpdateFields) . " WHERE personelid = ?";
                    $this->dbManager->executeQuery($contactUpdateSql, $contactUpdateParams);
                } else {
                    // Insert new contact
                    // Get next ID for iletisim table
                    $idStmt = $this->dbManager->executeQuery("SELECT COALESCE(MAX(iletisimid), 0) + 1 as next_id FROM iletisim");
                    $nextId = $idStmt->fetch()['next_id'];
                    
                    $contactSql = "INSERT INTO iletisim (iletisimid, personelid, kisisel_cep_no, kisisel_mail) VALUES (?, ?, ?, ?)";
                    $contactParams = [
                        $nextId,
                        $id,
                        $contactData['telefon'] ?? null,
                        $contactData['email'] ?? null
                    ];
                    $this->dbManager->executeQuery($contactSql, $contactParams);
                }
            }
            
            $this->dbManager->commit();
            
            // Log successful employee update
            $this->logger->info('Employee updated successfully', [
                'employee_id' => $id,
                'data' => array_intersect_key($data, array_flip(['ad', 'soyad', 'sicil_no']))
            ]);
            
            // Trigger employee updated event
            $this->triggerEvent('employee.updated', [
                'employee_id' => $id,
                'data' => $data
            ]);
            
            return $this->successResponse(['message' => 'Employee updated successfully']);
            
        } catch (Exception $e) {
            $this->dbManager->rollback();
            $this->logger->error('Failed to update employee', ['error' => $e->getMessage(), 'id' => $id]);
            return $this->errorResponse('Failed to update employee', 500);
        }
    }
    
    /**
     * Delete employee
     */
    private function deleteEmployee($id, $request) {
        try {
            // Check if employee exists
            $existsStmt = $this->dbManager->executeQuery('SELECT personelid FROM personel WHERE personelid = ?', [$id]);
            if (!$existsStmt->fetch()) {
                return $this->errorResponse('Employee not found', 404);
            }
            
            $this->dbManager->beginTransaction();
            
            // Soft delete by updating status
            $this->dbManager->executeQuery('UPDATE personel SET status = ? WHERE personelid = ?', ['deleted', $id]);
            
            $this->dbManager->commit();
            
            // Log successful employee deletion
            $this->logger->info('Employee deleted successfully', [
                'employee_id' => $id
            ]);
            
            // Trigger employee deleted event
            $this->triggerEvent('employee.deleted', ['employee_id' => $id]);
            
            return $this->successResponse(['message' => 'Employee deleted successfully']);
            
        } catch (Exception $e) {
            $this->dbManager->rollback();
            $this->logger->error('Failed to delete employee', ['error' => $e->getMessage(), 'id' => $id]);
            return $this->errorResponse('Failed to delete employee', 500);
        }
    }
    
    /**
     * Handle departments API endpoints
     */
    private function handleDepartmentsApi($request) {
        // Similar implementation for departments
        // Simplified for brevity
        return $this->successResponse(['message' => 'Departments API - Implementation needed']);
    }
    
    /**
     * Handle leaves API endpoints
     */
    private function handleLeavesApi($request) {
        // Implementation for leave management API
        return $this->successResponse(['message' => 'Leaves API - Implementation needed']);
    }
    
    /**
     * Handle positions API endpoints
     */
    private function handlePositionsApi($request) {
        // Implementation for positions API
        return $this->successResponse(['message' => 'Positions API - Implementation needed']);
    }
    
    /**
     * Handle contacts API endpoints
     */
    private function handleContactsApi($request) {
        // Implementation for contacts API
        return $this->successResponse(['message' => 'Contacts API - Implementation needed']);
    }
    
    /**
     * Handle health API endpoints
     */
    private function handleHealthApi($request) {
        return $this->successResponse([
            'status' => 'ok',
            'module' => 'hr',
            'version' => '1.0.0',
            'timestamp' => date('c')
        ]);
    }
    
    /**
     * Handle events API endpoints
     */
    private function handleEventsApi($request) {
        // Implementation for event system API
        return $this->successResponse(['message' => 'Events API - Implementation needed']);
    }
    
    /**
     * Handle integration API endpoints
     */
    private function handleIntegrationApi($request) {
        $segments = $request['segments'];
        
        if (count($segments) >= 2 && $segments[1] === 'schema') {
            return $this->getIntegrationSchema($request);
        }
        
        return $this->successResponse([
            'module' => 'hr',
            'version' => '1.0.0',
            'endpoints' => [
                'employees' => '/api/v1/employees',
                'departments' => '/api/v1/departments',
                'leaves' => '/api/v1/leaves',
                'positions' => '/api/v1/positions',
                'contacts' => '/api/v1/contacts'
            ]
        ]);
    }
    
    /**
     * Get integration schema for other ERP modules
     */
    private function getIntegrationSchema($request) {
        return $this->successResponse([
            'schema_version' => '1.0',
            'module' => 'hr',
            'data_models' => [
                'employee' => [
                    'id' => 'integer',
                    'first_name' => 'string',
                    'last_name' => 'string',
                    'department_id' => 'integer',
                    'position_id' => 'integer',
                    'email' => 'string',
                    'phone' => 'string',
                    'status' => 'string'
                ],
                'department' => [
                    'id' => 'integer',
                    'name' => 'string',
                    'manager_id' => 'integer',
                    'budget' => 'decimal'
                ]
            ],
            'events' => [
                'employee.created',
                'employee.updated',
                'employee.deleted',
                'department.created',
                'department.updated',
                'leave.requested',
                'leave.approved'
            ]
        ]);
    }
    
    /**
     * Trigger event for other ERP modules
     */
    private function triggerEvent($eventType, $data) {
        try {
            $eventData = [
                'event_type' => $eventType,
                'module' => 'hr',
                'data' => $data,
                'timestamp' => date('c'),
                'event_id' => uniqid('hr_', true)
            ];
            
            // Store in events table for other modules to consume
            $this->dbManager->executeQuery(
                'INSERT INTO erp_events (event_type, module, data, created_at) VALUES (?, ?, ?, NOW())',
                [$eventType, 'hr', json_encode($eventData)],
                'main'
            );
            
            // Call webhook endpoints if configured
            $this->callWebhooks($eventType, $eventData);
            
        } catch (Exception $e) {
            $this->logger->error('Failed to trigger event', ['error' => $e->getMessage(), 'event' => $eventType]);
        }
    }
    
    /**
     * Call webhook endpoints for event notifications
     */
    private function callWebhooks($eventType, $eventData) {
        // Get registered webhooks for this event type
        try {
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM webhook_endpoints WHERE event_type = ? OR event_type = "*" AND active = 1',
                [$eventType],
                'main'
            );
            
            $webhooks = $stmt->fetchAll();
            
            foreach ($webhooks as $webhook) {
                $this->sendWebhook($webhook['url'], $eventData, $webhook['secret']);
            }
            
        } catch (Exception $e) {
            $this->logger->error('Failed to process webhooks', ['error' => $e->getMessage()]);
        }
    }
    
    /**
     * Send webhook notification
     */
    private function sendWebhook($url, $data, $secret = null) {
        $payload = json_encode($data);
        $headers = [
            'Content-Type: application/json',
            'User-Agent: example_company-ERP-HR-Webhook/1.0'
        ];
        
        if ($secret) {
            $signature = hash_hmac('sha256', $payload, $secret);
            $headers[] = 'X-Hub-Signature-256: sha256=' . $signature;
        }
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode >= 200 && $httpCode < 300) {
            $this->logger->info('Webhook sent successfully', ['url' => $url, 'event' => $data['event_type']]);
        } else {
            $this->logger->warning('Webhook failed', ['url' => $url, 'code' => $httpCode, 'response' => $response]);
        }
    }
    
    /**
     * Log API access
     */
    private function logApiAccess($request, $response) {
        try {
            $this->dbManager->executeQuery(
                'INSERT INTO api_access_log (endpoint, method, ip_address, response_code, created_at) VALUES (?, ?, ?, ?, NOW())',
                [
                    $request['path'],
                    $request['method'],
                    $request['ip'],
                    $response['code'] ?? 200
                ],
                'auth'
            );
        } catch (Exception $e) {
            // Silently fail logging to not disrupt API
        }
    }
    
    /**
     * Return success response
     */
    private function successResponse($data, $code = 200) {
        http_response_code($code);
        header('Content-Type: application/json');
        
        $response = [
            'success' => true,
            'code' => $code,
            'timestamp' => date('c')
        ];
        
        if (is_array($data) && isset($data['data'])) {
            $response = array_merge($response, $data);
        } else {
            $response['data'] = $data;
        }
        
        echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return $response;
    }
    
    /**
     * Return error response
     */
    private function errorResponse($message, $code = 400) {
        http_response_code($code);
        header('Content-Type: application/json');
        
        $response = [
            'success' => false,
            'code' => $code,
            'message' => $message,
            'timestamp' => date('c')
        ];
        
        echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return $response;
    }
}

?> 