<?php
/**
 * ERP Event Management System
 * Handles inter-module communication through events and webhooks
 */

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/db.php';

class EventManager {
    private static $instance = null;
    private $config;
    private $logger;
    private $dbManager;
    private $listeners = [];
    
    private function __construct() {
        $this->config = Config::getInstance();
        $this->logger = Logger::getInstance();
        $this->dbManager = DatabaseManager::getInstance();
        
        // Load registered event listeners
        $this->loadEventListeners();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Load registered event listeners from database
     */
    private function loadEventListeners() {
        try {
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM event_listeners WHERE active = 1 ORDER BY priority DESC',
                [],
                'main'
            );
            
            $listeners = $stmt->fetchAll();
            
            foreach ($listeners as $listener) {
                $eventType = $listener['event_type'];
                if (!isset($this->listeners[$eventType])) {
                    $this->listeners[$eventType] = [];
                }
                $this->listeners[$eventType][] = $listener;
            }
            
        } catch (Exception $e) {
            $this->logger->warning('Failed to load event listeners', ['error' => $e->getMessage()]);
        }
    }
    
    /**
     * Emit an event to all registered listeners
     */
    public function emit($eventType, $data, $source = 'hr') {
        try {
            $eventId = uniqid($source . '_', true);
            
            $eventData = [
                'event_id' => $eventId,
                'event_type' => $eventType,
                'source_module' => $source,
                'data' => $data,
                'timestamp' => date('c'),
                'processed' => false
            ];
            
            // Store event in database
            $this->storeEvent($eventData);
            
            // Process immediate listeners
            $this->processListeners($eventType, $eventData);
            
            // Send webhook notifications
            $this->sendWebhookNotifications($eventType, $eventData);
            
            // Log event
            $this->logger->info('Event emitted', [
                'event_id' => $eventId,
                'event_type' => $eventType,
                'source' => $source
            ]);
            
            return $eventId;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to emit event', [
                'event_type' => $eventType,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    /**
     * Store event in database for processing by other modules
     */
    private function storeEvent($eventData) {
        try {
            $this->dbManager->executeQuery(
                'INSERT INTO erp_events (event_id, event_type, source_module, data, created_at, processed) VALUES (?, ?, ?, ?, NOW(), ?)',
                [
                    $eventData['event_id'],
                    $eventData['event_type'],
                    $eventData['source_module'],
                    json_encode($eventData['data']),
                    $eventData['processed'] ? 1 : 0
                ],
                'main'
            );
            
        } catch (Exception $e) {
            $this->logger->error('Failed to store event', ['error' => $e->getMessage()]);
        }
    }
    
    /**
     * Process registered listeners for an event
     */
    private function processListeners($eventType, $eventData) {
        // Process wildcard listeners (*)
        if (isset($this->listeners['*'])) {
            foreach ($this->listeners['*'] as $listener) {
                $this->executeListener($listener, $eventData);
            }
        }
        
        // Process specific event listeners
        if (isset($this->listeners[$eventType])) {
            foreach ($this->listeners[$eventType] as $listener) {
                $this->executeListener($listener, $eventData);
            }
        }
    }
    
    /**
     * Execute a specific event listener
     */
    private function executeListener($listener, $eventData) {
        try {
            switch ($listener['listener_type']) {
                case 'webhook':
                    $this->callWebhook($listener['endpoint_url'], $eventData, $listener['secret']);
                    break;
                
                case 'internal':
                    $this->callInternalHandler($listener['handler_class'], $listener['handler_method'], $eventData);
                    break;
                
                case 'queue':
                    $this->queueEvent($listener['queue_name'], $eventData);
                    break;
                
                default:
                    $this->logger->warning('Unknown listener type', ['type' => $listener['listener_type']]);
            }
            
        } catch (Exception $e) {
            $this->logger->error('Failed to execute listener', [
                'listener_id' => $listener['id'],
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Call webhook endpoint
     */
    private function callWebhook($url, $eventData, $secret = null) {
        $payload = json_encode($eventData);
        $headers = [
            'Content-Type: application/json',
            'User-Agent: example_company-ERP-Event-System/1.0',
            'X-Event-ID: ' . $eventData['event_id'],
            'X-Event-Type: ' . $eventData['event_type'],
            'X-Source-Module: ' . $eventData['source_module']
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
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            $this->logger->error('Webhook curl error', ['url' => $url, 'error' => $error]);
            return false;
        }
        
        if ($httpCode >= 200 && $httpCode < 300) {
            $this->logger->info('Webhook sent successfully', [
                'url' => $url,
                'event_type' => $eventData['event_type'],
                'response_code' => $httpCode
            ]);
            return true;
        } else {
            $this->logger->warning('Webhook failed', [
                'url' => $url,
                'response_code' => $httpCode,
                'response' => substr($response, 0, 500)
            ]);
            return false;
        }
    }
    
    /**
     * Call internal event handler
     */
    private function callInternalHandler($className, $methodName, $eventData) {
        try {
            if (class_exists($className)) {
                $handler = new $className();
                if (method_exists($handler, $methodName)) {
                    $handler->$methodName($eventData);
                    return true;
                } else {
                    $this->logger->error('Handler method not found', ['class' => $className, 'method' => $methodName]);
                }
            } else {
                $this->logger->error('Handler class not found', ['class' => $className]);
            }
            
        } catch (Exception $e) {
            $this->logger->error('Internal handler failed', [
                'class' => $className,
                'method' => $methodName,
                'error' => $e->getMessage()
            ]);
        }
        
        return false;
    }
    
    /**
     * Queue event for asynchronous processing
     */
    private function queueEvent($queueName, $eventData) {
        try {
            $this->dbManager->executeQuery(
                'INSERT INTO event_queue (queue_name, event_data, created_at, status) VALUES (?, ?, NOW(), ?)',
                [$queueName, json_encode($eventData), 'pending'],
                'main'
            );
            
            $this->logger->info('Event queued', ['queue' => $queueName, 'event_id' => $eventData['event_id']]);
            
        } catch (Exception $e) {
            $this->logger->error('Failed to queue event', ['queue' => $queueName, 'error' => $e->getMessage()]);
        }
    }
    
    /**
     * Send webhook notifications to registered endpoints
     */
    private function sendWebhookNotifications($eventType, $eventData) {
        try {
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM webhook_endpoints WHERE (event_type = ? OR event_type = "*") AND active = 1',
                [$eventType],
                'main'
            );
            
            $webhooks = $stmt->fetchAll();
            
            foreach ($webhooks as $webhook) {
                $this->callWebhook($webhook['url'], $eventData, $webhook['secret']);
            }
            
        } catch (Exception $e) {
            $this->logger->error('Failed to send webhook notifications', ['error' => $e->getMessage()]);
        }
    }
    
    /**
     * Register an event listener
     */
    public function registerListener($eventType, $listenerType, $config) {
        try {
            $params = [
                $eventType,
                $listenerType,
                $config['endpoint_url'] ?? null,
                $config['handler_class'] ?? null,
                $config['handler_method'] ?? null,
                $config['queue_name'] ?? null,
                $config['secret'] ?? null,
                $config['priority'] ?? 10,
                1 // active
            ];
            
            $this->dbManager->executeQuery(
                'INSERT INTO event_listeners (event_type, listener_type, endpoint_url, handler_class, handler_method, queue_name, secret, priority, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                $params,
                'main'
            );
            
            // Reload listeners
            $this->loadEventListeners();
            
            $this->logger->info('Event listener registered', ['event_type' => $eventType, 'type' => $listenerType]);
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to register event listener', ['error' => $e->getMessage()]);
            return false;
        }
    }
    
    /**
     * Register webhook endpoint
     */
    public function registerWebhook($url, $eventTypes = ['*'], $secret = null, $description = null) {
        try {
            foreach ($eventTypes as $eventType) {
                $this->dbManager->executeQuery(
                    'INSERT INTO webhook_endpoints (url, event_type, secret, description, active, created_at) VALUES (?, ?, ?, ?, 1, NOW())',
                    [$url, $eventType, $secret, $description],
                    'main'
                );
            }
            
            $this->logger->info('Webhook registered', ['url' => $url, 'events' => $eventTypes]);
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to register webhook', ['error' => $e->getMessage()]);
            return false;
        }
    }
    
    /**
     * Get unprocessed events for a module
     */
    public function getUnprocessedEvents($targetModule, $limit = 100) {
        try {
            $stmt = $this->dbManager->executeQuery(
                'SELECT * FROM erp_events WHERE (target_module = ? OR target_module IS NULL) AND processed = 0 ORDER BY created_at ASC LIMIT ?',
                [$targetModule, $limit],
                'main'
            );
            
            return $stmt->fetchAll();
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get unprocessed events', ['error' => $e->getMessage()]);
            return [];
        }
    }
    
    /**
     * Mark event as processed
     */
    public function markEventProcessed($eventId, $processingResult = null) {
        try {
            $this->dbManager->executeQuery(
                'UPDATE erp_events SET processed = 1, processed_at = NOW(), processing_result = ? WHERE event_id = ?',
                [json_encode($processingResult), $eventId],
                'main'
            );
            
            return true;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to mark event as processed', ['error' => $e->getMessage()]);
            return false;
        }
    }
    
    /**
     * Process queued events
     */
    public function processQueue($queueName = null, $limit = 50) {
        try {
            $sql = 'SELECT * FROM event_queue WHERE status = "pending"';
            $params = [];
            
            if ($queueName) {
                $sql .= ' AND queue_name = ?';
                $params[] = $queueName;
            }
            
            $sql .= ' ORDER BY created_at ASC LIMIT ?';
            $params[] = $limit;
            
            $stmt = $this->dbManager->executeQuery($sql, $params, 'main');
            $queuedEvents = $stmt->fetchAll();
            
            foreach ($queuedEvents as $queuedEvent) {
                $this->processQueuedEvent($queuedEvent);
            }
            
            return count($queuedEvents);
            
        } catch (Exception $e) {
            $this->logger->error('Failed to process queue', ['error' => $e->getMessage()]);
            return 0;
        }
    }
    
    /**
     * Process a single queued event
     */
    private function processQueuedEvent($queuedEvent) {
        try {
            // Update status to processing
            $this->dbManager->executeQuery(
                'UPDATE event_queue SET status = "processing", started_at = NOW() WHERE id = ?',
                [$queuedEvent['id']],
                'main'
            );
            
            $eventData = json_decode($queuedEvent['event_data'], true);
            
            // Process the event
            $this->processListeners($eventData['event_type'], $eventData);
            
            // Mark as completed
            $this->dbManager->executeQuery(
                'UPDATE event_queue SET status = "completed", completed_at = NOW() WHERE id = ?',
                [$queuedEvent['id']],
                'main'
            );
            
            $this->logger->info('Queued event processed', ['queue_id' => $queuedEvent['id']]);
            
        } catch (Exception $e) {
            // Mark as failed
            $this->dbManager->executeQuery(
                'UPDATE event_queue SET status = "failed", error_message = ?, failed_at = NOW() WHERE id = ?',
                [$e->getMessage(), $queuedEvent['id']],
                'main'
            );
            
            $this->logger->error('Failed to process queued event', [
                'queue_id' => $queuedEvent['id'],
                'error' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Get event statistics
     */
    public function getEventStats($days = 7) {
        try {
            $stats = [];
            
            // Event counts by type
            $stmt = $this->dbManager->executeQuery(
                'SELECT event_type, COUNT(*) as count FROM erp_events WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY) GROUP BY event_type',
                [$days],
                'main'
            );
            $stats['events_by_type'] = $stmt->fetchAll();
            
            // Processing status
            $stmt = $this->dbManager->executeQuery(
                'SELECT processed, COUNT(*) as count FROM erp_events WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY) GROUP BY processed',
                [$days],
                'main'
            );
            $stats['processing_status'] = $stmt->fetchAll();
            
            // Queue status
            $stmt = $this->dbManager->executeQuery(
                'SELECT status, COUNT(*) as count FROM event_queue WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY) GROUP BY status',
                [$days],
                'main'
            );
            $stats['queue_status'] = $stmt->fetchAll();
            
            return $stats;
            
        } catch (Exception $e) {
            $this->logger->error('Failed to get event statistics', ['error' => $e->getMessage()]);
            return [];
        }
    }
}

?> 