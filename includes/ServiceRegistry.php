<?php
/**
 * ERP Service Registry
 * Enables service discovery and health monitoring across ERP modules
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/db.php';

class ServiceRegistry {
    private static $instance = null;
    private $config;
    private $logger;
    private $dbManager;
    
    // Service status constants
    const STATUS_HEALTHY = 'healthy';
    const STATUS_UNHEALTHY = 'unhealthy';
    const STATUS_UNKNOWN = 'unknown';
    
    // Heartbeat timeout (seconds)
    const HEARTBEAT_TIMEOUT = 300; // 5 minutes
    
    private function __construct() {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->dbManager = DatabaseManager::getInstance();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Register a service in the registry
     */
    public function registerService($serviceName, $serviceVersion, $endpointUrl, $capabilities = [], $metadata = []) {
        try {
            // Generate health check URL
            $healthCheckUrl = rtrim($endpointUrl, '/') . '/health';
            
            // Prepare service data
            $serviceData = [
                'service_name' => $serviceName,
                'service_version' => $serviceVersion,
                'endpoint_url' => $endpointUrl,
                'health_check_url' => $healthCheckUrl,
                'capabilities' => json_encode($capabilities),
                'metadata' => json_encode($metadata),
                'status' => self::STATUS_UNKNOWN,
                'last_heartbeat' => date('Y-m-d H:i:s')
            ];
            
            // Check if service already exists
            $existingService = $this->getService($serviceName, $serviceVersion);
            
            if ($existingService) {
                // Update existing service
                $this->dbManager->executeQuery(
                    'UPDATE service_registry SET endpoint_url = ?, health_check_url = ?, capabilities = ?, metadata = ?, last_heartbeat = NOW(), updated_at = NOW() WHERE service_name = ? AND service_version = ?',
                    [
                        $endpointUrl,
                        $healthCheckUrl,
                        json_encode($capabilities),
                        json_encode($metadata),
                        $serviceName,
                        $serviceVersion
                    ],
                    'main'
                );
                
                $this->logger->info('Service updated in registry', [
                    'service' => $serviceName,
                    'version' => $serviceVersion,
                    'endpoint' => $endpointUrl
                ]);
            } else {
                // Register new service
                $this->dbManager->executeQuery(
                    'INSERT INTO service_registry (service_name, service_version, endpoint_url, health_check_url, capabilities, metadata, status, last_heartbeat) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
                    [
                        $serviceName,
                        $serviceVersion,
                        $endpointUrl,
                        $healthCheckUrl,
                        json_encode($capabilities),
                        json_encode($metadata),
                        self::STATUS_UNKNOWN
                    ],
                    'main'
                );
                
                $this->logger->info('Service registered', [
                    'service' => $serviceName,
                    'version' => $serviceVersion,
                    'endpoint' => $endpointUrl
                ]);
            }
            
            // Perform initial health check
            $this->checkServiceHealth($serviceName, $serviceVersion);
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to register service', [
                'service' => $serviceName,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Get a specific service
     */
    public function getService($serviceName, $serviceVersion = null) {
        try {
            if ($serviceVersion) {
                $stmt = $this->dbManager->executeQuery(
                    'SELECT * FROM service_registry WHERE service_name = ? AND service_version = ?',
                    [$serviceName, $serviceVersion],
                    'main'
                );
            } else {
                // Get latest version
                $stmt = $this->dbManager->executeQuery(
                    'SELECT * FROM service_registry WHERE service_name = ? ORDER BY service_version DESC LIMIT 1',
                    [$serviceName],
                    'main'
                );
            }
            
            $service = $stmt->fetch();
            
            if ($service) {
                $service['capabilities'] = json_decode($service['capabilities'], true);
                $service['metadata'] = json_decode($service['metadata'], true);
            }
            
            return $service;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get service', [
                'service' => $serviceName,
                'version' => $serviceVersion,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * Get all services
     */
    public function getAllServices($status = null) {
        try {
            $sql = 'SELECT * FROM service_registry';
            $params = [];
            
            if ($status) {
                $sql .= ' WHERE status = ?';
                $params[] = $status;
            }
            
            $sql .= ' ORDER BY service_name, service_version DESC';
            
            $stmt = $this->dbManager->executeQuery($sql, $params, 'main');
            $services = $stmt->fetchAll();
            
            foreach ($services as &$service) {
                $service['capabilities'] = json_decode($service['capabilities'], true);
                $service['metadata'] = json_decode($service['metadata'], true);
            }
            
            return $services;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get all services', ['error' => $e->getMessage()]);
            return [];
        }
    }
    
    /**
     * Get services by capability
     */
    public function getServicesByCapability($capability) {
        try {
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM service_registry WHERE JSON_CONTAINS(capabilities, ?) AND status = ?',
                [json_encode($capability), self::STATUS_HEALTHY],
                'main'
            );
            
            $services = $stmt->fetchAll();
            
            foreach ($services as &$service) {
                $service['capabilities'] = json_decode($service['capabilities'], true);
                $service['metadata'] = json_decode($service['metadata'], true);
            }
            
            return $services;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get services by capability', [
                'capability' => $capability,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * Update service heartbeat
     */
    public function heartbeat($serviceName, $serviceVersion, $status = self::STATUS_HEALTHY) {
        try {
            $this->dbManager->executeQuery(
                'UPDATE service_registry SET status = ?, last_heartbeat = NOW(), updated_at = NOW() WHERE service_name = ? AND service_version = ?',
                [$status, $serviceName, $serviceVersion],
                'main'
            );
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to update heartbeat', [
                'service' => $serviceName,
                'version' => $serviceVersion,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Check health of a specific service
     */
    public function checkServiceHealth($serviceName, $serviceVersion = null) {
        try {
            $service = $this->getService($serviceName, $serviceVersion);
            
            if (!$service) {
                return false;
            }
            
            $healthCheckUrl = $service['health_check_url'];
            
            // Perform health check
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $healthCheckUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER => ['Accept: application/json']
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            
            $status = self::STATUS_UNHEALTHY;
            
            if (!$error && $httpCode >= 200 && $httpCode < 300) {
                // Try to decode response
                $healthData = json_decode($response, true);
                
                if ($healthData && isset($healthData['status'])) {
                    $status = $healthData['status'] === 'ok' ? self::STATUS_HEALTHY : self::STATUS_UNHEALTHY;
                } else {
                    $status = self::STATUS_HEALTHY; // Service responded successfully
                }
            }
            
            // Update service status
            $this->dbManager->executeQuery(
                'UPDATE service_registry SET status = ?, last_heartbeat = NOW() WHERE service_name = ? AND service_version = ?',
                [$status, $serviceName, $service['service_version']],
                'main'
            );
            
            $this->logger->debug('Service health check completed', [
                'service' => $serviceName,
                'version' => $service['service_version'],
                'status' => $status,
                'http_code' => $httpCode
            ]);
            
            return $status === self::STATUS_HEALTHY;
            
        } catch (Exception $e) {
            $this->logger->error('Health check failed', [
                'service' => $serviceName,
                'version' => $serviceVersion,
                'error' => $e->getMessage()
            ]);
            
            // Mark service as unhealthy
            if ($service) {
                $this->dbManager->executeQuery(
                    'UPDATE service_registry SET status = ? WHERE service_name = ? AND service_version = ?',
                    [self::STATUS_UNHEALTHY, $serviceName, $service['service_version']],
                    'main'
                );
            }
            
            return false;
        }
    }
    
    /**
     * Check health of all registered services
     */
    public function checkAllServicesHealth() {
        try {
            $services = $this->getAllServices();
            $results = [];
            
            foreach ($services as $service) {
                $isHealthy = $this->checkServiceHealth($service['service_name'], $service['service_version']);
                $results[] = [
                    'service_name' => $service['service_name'],
                    'service_version' => $service['service_version'],
                    'healthy' => $isHealthy,
                    'endpoint' => $service['endpoint_url']
                ];
            }
            
            $healthyCount = count(array_filter($results, function($r) { return $r['healthy']; }));
            
            $this->logger->info('Global health check completed', [
                'total_services' => count($results),
                'healthy_services' => $healthyCount,
                'unhealthy_services' => count($results) - $healthyCount
            ]);
            
            return $results;
            
        } catch (Exception $e) {
            $this->logger->error('Global health check failed', ['error' => $e->getMessage()]);
            return [];
        }
    }
    
    /**
     * Remove stale services (no heartbeat for extended period)
     */
    public function cleanupStaleServices() {
        try {
            $cutoffTime = date('Y-m-d H:i:s', time() - (self::HEARTBEAT_TIMEOUT * 4)); // 4x timeout
            
            $stmt = $this->dbManager->executeQuery(
                'SELECT service_name, service_version FROM service_registry WHERE last_heartbeat < ?',
                [$cutoffTime],
                'main'
            );
            
            $staleServices = $stmt->fetchAll();
            
            if (!empty($staleServices)) {
                $this->dbManager->executeQuery(
                    'DELETE FROM service_registry WHERE last_heartbeat < ?',
                    [$cutoffTime],
                    'main'
                );
                
                $this->logger->info('Cleaned up stale services', [
                    'count' => count($staleServices),
                    'services' => $staleServices
                ]);
            }
            
            return count($staleServices);
            
        } catch (Exception $e) {
            $this->logger->error('Failed to cleanup stale services', ['error' => $e->getMessage()]);
            return 0;
        }
    }
    
    /**
     * Discover services by type/category
     */
    public function discoverServices($serviceType = null, $requiredCapabilities = []) {
        try {
            $sql = 'SELECT * FROM service_registry WHERE status = ?';
            $params = [self::STATUS_HEALTHY];
            
            if ($serviceType) {
                $sql .= ' AND JSON_EXTRACT(metadata, "$.type") = ?';
                $params[] = $serviceType;
            }
            
            foreach ($requiredCapabilities as $capability) {
                $sql .= ' AND JSON_CONTAINS(capabilities, ?)';
                $params[] = json_encode($capability);
            }
            
            $sql .= ' ORDER BY service_name, service_version DESC';
            
            $stmt = $this->dbManager->executeQuery($sql, $params, 'main');
            $services = $stmt->fetchAll();
            
            foreach ($services as &$service) {
                $service['capabilities'] = json_decode($service['capabilities'], true);
                $service['metadata'] = json_decode($service['metadata'], true);
            }
            
            return $services;
            
        } catch (Exception $e) {
            $this->logger->error('Service discovery failed', [
                'type' => $serviceType,
                'capabilities' => $requiredCapabilities,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * Get service endpoint with load balancing
     */
    public function getServiceEndpoint($serviceName, $loadBalancing = 'round_robin') {
        try {
            $services = $this->getAllServices(self::STATUS_HEALTHY);
            $targetServices = array_filter($services, function($s) use ($serviceName) {
                return $s['service_name'] === $serviceName;
            });
            
            if (empty($targetServices)) {
                return null;
            }
            
            switch ($loadBalancing) {
                case 'random':
                    $service = $targetServices[array_rand($targetServices)];
                    break;
                
                case 'latest_version':
                    usort($targetServices, function($a, $b) {
                        return version_compare($b['service_version'], $a['service_version']);
                    });
                    $service = $targetServices[0];
                    break;
                
                case 'round_robin':
                default:
                    // Simple round-robin based on current time
                    $index = time() % count($targetServices);
                    $service = array_values($targetServices)[$index];
                    break;
            }
            
            return $service['endpoint_url'];
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get service endpoint', [
                'service' => $serviceName,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
    
    /**
     * Deregister a service
     */
    public function deregisterService($serviceName, $serviceVersion) {
        try {
            $this->dbManager->executeQuery(
                'DELETE FROM service_registry WHERE service_name = ? AND service_version = ?',
                [$serviceName, $serviceVersion],
                'main'
            );
            
            $this->logger->info('Service deregistered', [
                'service' => $serviceName,
                'version' => $serviceVersion
            ]);
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to deregister service', [
                'service' => $serviceName,
                'version' => $serviceVersion,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Get service registry statistics
     */
    public function getRegistryStats() {
        try {
            $stats = [];
            
            // Total services
            $stmt = $this->dbManager->executeQuery('SELECT COUNT(*) as total FROM service_registry', [], 'main');
            $stats['total_services'] = $stmt->fetch()['total'];
            
            // Services by status
            $stmt = $this->dbManager->executeQuery(
                'SELECT status, COUNT(*) as count FROM service_registry GROUP BY status',
                [],
                'main'
            );
            $statusCounts = $stmt->fetchAll();
            $stats['by_status'] = [];
            foreach ($statusCounts as $statusCount) {
                $stats['by_status'][$statusCount['status']] = $statusCount['count'];
            }
            
            // Services by name
            $stmt = $this->dbManager->executeQuery(
                'SELECT service_name, COUNT(*) as versions FROM service_registry GROUP BY service_name',
                [],
                'main'
            );
            $stats['by_service'] = $stmt->fetchAll();
            
            // Recently active services
            $stmt = $this->dbManager->executeQuery(
                'SELECT COUNT(*) as active FROM service_registry WHERE last_heartbeat >= DATE_SUB(NOW(), INTERVAL ? SECOND)',
                [self::HEARTBEAT_TIMEOUT],
                'main'
            );
            $stats['recently_active'] = $stmt->fetch()['active'];
            
            return $stats;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get registry statistics', ['error' => $e->getMessage()]);
            return [];
        }
    }
}

?> 