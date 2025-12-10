<?php
// ======================================================
// FilterX Telegram Bot - Webhook Version for Render.com
// ======================================================

// Log errors for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Define JSON file paths
define('FILTERS_FILE', __DIR__ . '/filters.json');
define('PENDING_FILE', __DIR__ . '/pending_filters.json');
define('ERROR_LOG_FILE', __DIR__ . '/error.log');

// ======================================================
// HELPER FUNCTIONS
// ======================================================

/**
 * Load JSON data from file
 */
function load_json($path) {
    if (!file_exists($path)) {
        // Create empty file if doesn't exist
        file_put_contents($path, json_encode([]));
        chmod($path, 0666); // Read/write permissions
        return [];
    }
    
    try {
        $content = file_get_contents($path);
        if (empty($content)) {
            return [];
        }
        $data = json_decode($content, true);
        return is_array($data) ? $data : [];
    } catch (Exception $e) {
        log_error("Error loading JSON from {$path}: " . $e->getMessage());
        return [];
    }
}

/**
 * Save JSON data to file
 */
function save_json($path, $data) {
    try {
        $tempFile = $path . '.tmp';
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        
        if (file_put_contents($tempFile, $json) === false) {
            throw new Exception("Failed to write temp file");
        }
        
        if (!rename($tempFile, $path)) {
            throw new Exception("Failed to rename temp file");
        }
        
        chmod($path, 0666); // Ensure write permissions
        return true;
    } catch (Exception $e) {
        log_error("Error saving JSON to {$path}: " . $e->getMessage());
        return false;
    }
}

/**
 * Log errors to file
 */
function log_error($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] {$message}\n";
    file_put_contents(ERROR_LOG_FILE, $logMessage, FILE_APPEND);
}

/**
 * Send JSON response
 */
function json_response($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

/**
 * Check if user is admin in a chat
 */
function is_admin($bot, $chatId, $userId) {
    try {
        $member = $bot->getChatMember($chatId, $userId);
        $status = $member->getStatus();
        return in_array($status, ['administrator', 'creator']);
    } catch (Exception $e) {
        log_error("Admin check failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Create fancy font text
 */
function fancy_font($text) {
    $normal = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
    $fancy  = "𝗮𝗯𝗰𝗱𝗲𝗳𝗴𝗵𝗶𝗷𝗸𝗹𝗺𝗻𝗼𝗽𝗾𝗿𝘀𝘁𝘂𝘃𝘄𝘅𝘆𝘇𝗔𝗕𝗖𝗗𝗘𝗙𝗚𝗛𝗜𝗝𝗞𝗟𝗠𝗡𝗢𝗣𝗤𝗥𝗦𝗧𝗨𝗩𝗪𝗫𝗬𝗭𝟬𝟭𝟮𝟯𝟰𝟱𝟲𝟳𝟴𝟵";
    return strtr($text, $normal, $fancy);
}

// ======================================================
// MAIN APPLICATION LOGIC
// ======================================================

// Check if required environment variables exist
if (!getenv('BOT_TOKEN')) {
    log_error("BOT_TOKEN environment variable is not set");
    json_response(['error' => 'BOT_TOKEN not configured'], 500);
}

// Load environment variables
$botToken = getenv('BOT_TOKEN');
$ownerMention = getenv('OWNER_MENTION') ?: '@Basit_ur';
$webhookUrl = getenv('WEBHOOK_URL');

// Load data from JSON files
$filtersData = load_json(FILTERS_FILE);
$pendingFilters = load_json(PENDING_FILE);

// Initialize global timer for /delall command
$delallTimers = [];

// Load Telegram Bot API
require_once __DIR__ . '/vendor/autoload.php';

use TelegramBot\Api\BotApi;
use TelegramBot\Api\Client;
use TelegramBot\Api\Types\Update;
use TelegramBot\Api\Types\Message;
use TelegramBot\Api\Types\Chat;
use TelegramBot\Api\Types\User;
use TelegramBot\Api\Types\Inline\InlineKeyboardMarkup;
use TelegramBot\Api\Types\Inline\InlineKeyboardButton;
use TelegramBot\Api\Types\CallbackQuery;
use TelegramBot\Api\Types\PhotoSize;
use TelegramBot\Api\InvalidJsonException;

try {
    // Create bot instance
    $bot = new Client($botToken);
    
    // ======================================================
    // WEBHOOK MANAGEMENT ENDPOINTS
    // ======================================================
    
    // Handle GET requests (for setup and health checks)
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        
        // Set webhook endpoint
        if (isset($_GET['setwebhook'])) {
            if (!$webhookUrl) {
                $webhookUrl = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . 
                             $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
                $webhookUrl = str_replace('?setwebhook=1', '', $webhookUrl);
            }
            
            try {
                $result = $bot->setWebhook($webhookUrl);
                json_response([
                    'success' => true,
                    'message' => 'Webhook set successfully',
                    'webhook_url' => $webhookUrl,
                    'result' => $result
                ]);
            } catch (Exception $e) {
                json_response([
                    'success' => false,
                    'error' => $e->getMessage()
                ], 500);
            }
        }
        
        // Remove webhook endpoint
        if (isset($_GET['removewebhook'])) {
            try {
                $result = $bot->removeWebhook();
                json_response([
                    'success' => true,
                    'message' => 'Webhook removed successfully',
                    'result' => $result
                ]);
            } catch (Exception $e) {
                json_response([
                    'success' => false,
                    'error' => $e->getMessage()
                ], 500);
            }
        }
        
        // Get webhook info
        if (isset($_GET['getwebhookinfo'])) {
            try {
                $info = $bot->getWebhookInfo();
                json_response([
                    'success' => true,
                    'webhook_info' => $info
                ]);
            } catch (Exception $e) {
                json_response([
                    'success' => false,
                    'error' => $e->getMessage()
                ], 500);
            }
        }
        
        // Health check endpoint for Render
        json_response([
            'status' => 'online',
            'service' => 'FilterX Telegram Bot',
            'owner' => $ownerMention,
            'timestamp' => date('Y-m-d H:i:s'),
            'filters_count' => count($filtersData, COUNT_RECURSIVE),
            'pending_count' => count($pendingFilters)
        ]);
    }
    
    // ======================================================
    // HANDLE WEBHOOK UPDATES
    // ======================================================
    
    // Get the update data
    $input = file_get_contents('php://input');
    
    if (empty($input)) {
        json_response(['error' => 'No input received'], 400);
    }
    
    $data = json_decode($input, true);
    
    if (!$data) {
        json_response(['error' => 'Invalid JSON'], 400);
    }
    
    // Log the update for debugging
    log_error("Received update: " . substr($input, 0, 500));
    
    // Create Update object
    $update = Update::fromResponse($data);
    
    // Handle different types of updates
    $message = $update->getMessage();
    $callbackQuery = $update->getCallbackQuery();
    $editedMessage = $update->getEditedMessage();
    
    // ======================================================
    // MESSAGE HANDLERS
    // ======================================================
    
    if ($message) {
        $chat = $message->getChat();
        $from = $message->getFrom();
        $text = $message->getText();
        $chatId = $chat->getId();
        $userId = $from->getId();
       