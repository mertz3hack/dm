# Integration Guide

This guide explains how to integrate the Encrypted Messaging Platform into your existing web application.

## Integration Methods

### Method 1: Full UI Integration (Easiest)

This method includes the complete messaging UI.

```html
<!DOCTYPE html>
<html>
<head>
    <title>Your App - With Messaging</title>

    <!-- Your existing styles -->
    <link rel="stylesheet" href="your-styles.css">

    <!-- Messaging Platform Styles -->
    <link rel="stylesheet" href="path/to/encrypted-messaging/client/css/messaging.css">
</head>
<body>
    <!-- Your existing content -->
    <div id="your-app">
        <!-- Your app content -->
    </div>

    <!-- Messaging container (can be modal, sidebar, or full page) -->
    <div id="messaging-app"></div>

    <!-- Load libsodium -->
    <script src="https://cdn.jsdelivr.net/npm/libsodium-wrappers@0.7.11/dist/browsers/sodium.js"></script>

    <!-- Load messaging platform -->
    <script src="path/to/encrypted-messaging/client/js/encryption.js"></script>
    <script src="path/to/encrypted-messaging/client/js/websocket-client.js"></script>
    <script src="path/to/encrypted-messaging/client/js/messaging.js"></script>
    <script src="path/to/encrypted-messaging/client/js/ui.js"></script>

    <!-- Initialize -->
    <script>
        const messagingClient = new MessagingClient({
            apiBaseUrl: '/api',
            wsUrl: 'ws://localhost:8080'
        });

        const messagingUI = new MessagingUI('messaging-app', messagingClient);
    </script>
</body>
</html>
```

### Method 2: Headless Integration (Custom UI)

Use the messaging client with your own UI.

```javascript
// Initialize client
const client = new MessagingClient({
    apiBaseUrl: '/api',
    wsUrl: 'ws://localhost:8080'
});

await client.init();

// Login (assuming you have existing auth)
await client.login(username, password);

// Listen for messages
client.on('message', (data) => {
    // Display message in your custom UI
    displayMessage(data.message, data.fromUserId);
});

// Send message
async function sendMessage(toUserId, text) {
    await client.sendMessage(toUserId, text);
}

// Your custom UI code
document.getElementById('send-btn').addEventListener('click', () => {
    const message = document.getElementById('message-input').value;
    const recipientId = getSelectedRecipient();
    sendMessage(recipientId, message);
});
```

### Method 3: Modal/Popup Integration

Embed messaging as a modal that can be toggled.

```html
<!-- Your page -->
<button id="open-messages">💬 Messages</button>

<div id="messaging-modal" class="modal hidden">
    <div class="modal-content">
        <span class="close">&times;</span>
        <div id="messaging-app"></div>
    </div>
</div>

<style>
.modal {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    z-index: 1000;
}

.modal.hidden {
    display: none;
}

.modal-content {
    background: white;
    margin: 2% auto;
    width: 90%;
    height: 90%;
    border-radius: 8px;
}
</style>

<script>
// Initialize messaging
const client = new MessagingClient({...});
const ui = new MessagingUI('messaging-app', client);

// Toggle modal
document.getElementById('open-messages').onclick = () => {
    document.getElementById('messaging-modal').classList.remove('hidden');
};

document.querySelector('.close').onclick = () => {
    document.getElementById('messaging-modal').classList.add('hidden');
};
</script>
```

### Method 4: API-Only Integration

Use only the backend API without any provided frontend.

```javascript
// Your custom encryption implementation
class YourEncryption {
    async encryptMessage(message, recipientPublicKey) {
        // Your encryption logic using libsodium
        // Return { encryptedContent, nonce }
    }

    async decryptMessage(encryptedContent, nonce, senderPublicKey) {
        // Your decryption logic
        // Return plaintext
    }
}

// Your API calls
async function sendMessage(toUserId, message) {
    const encryption = new YourEncryption();

    // Get recipient's public key
    const recipient = await fetch(`/api/keys.php?action=get&userId=${toUserId}`, {
        headers: { 'Authorization': `Bearer ${yourToken}` }
    }).then(r => r.json());

    // Encrypt message
    const { encryptedContent, nonce } = await encryption.encryptMessage(
        message,
        recipient.public_key_encrypt
    );

    // Send to server
    await fetch('/api/messages.php?action=send', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Authorization': `Bearer ${yourToken}`
        },
        body: JSON.stringify({
            toUserId,
            encryptedContent,
            encryptedKey: nonce, // Simplified
            nonce
        })
    });
}
```

## Integration with Existing Authentication

### Scenario 1: Your app already has user authentication

```javascript
// After your existing login
async function onYourLoginSuccess(userData) {
    // Create messaging account if doesn't exist
    try {
        // Try to login to messaging platform
        await messagingClient.login(userData.username, 'messaging-password');
    } catch (error) {
        // If fails, register new messaging account
        await messagingClient.register(
            userData.username,
            userData.email,
            'messaging-password' // Or derive from your auth
        );
        await messagingClient.login(userData.username, 'messaging-password');
    }
}
```

### Scenario 2: Single Sign-On (SSO)

Modify `server/classes/User.php` to accept your SSO token:

```php
public function loginWithSSO($ssoToken) {
    // Verify SSO token with your auth server
    $userData = $this->verifySSOToken($ssoToken);

    if (!$userData) {
        throw new Exception("Invalid SSO token");
    }

    // Get or create user
    $user = $this->getUserByEmail($userData['email']);

    if (!$user) {
        // Auto-create user from SSO data
        // You'll need to handle key generation
    }

    // Generate JWT
    return $this->generateJWT($user['id']);
}
```

## Styling Customization

### Override default styles

```css
/* Your custom styles */
.encrypted-messaging {
    font-family: 'Your Font', sans-serif;
}

.encrypted-messaging .primary-btn {
    background: #your-brand-color;
}

.encrypted-messaging .message.sent .message-content {
    background: #your-message-color;
}
```

### Use CSS variables

```css
:root {
    --messaging-primary-color: #667eea;
    --messaging-background: #f8f9fa;
    --messaging-text: #333;
}

/* Update messaging.css to use variables */
.primary-btn {
    background: var(--messaging-primary-color);
}
```

## WebSocket Server Deployment

### Development
```bash
php server/websocket/server.php
```

### Production with Supervisor (Recommended)

Create `/etc/supervisor/conf.d/websocket-messaging.conf`:

```ini
[program:websocket-messaging]
command=/usr/bin/php /var/www/encrypted-messaging/server/websocket/server.php
directory=/var/www/encrypted-messaging/server/websocket
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/websocket-messaging.log
```

Start:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start websocket-messaging
```

### Production with systemd

Create `/etc/systemd/system/websocket-messaging.service`:

```ini
[Unit]
Description=Encrypted Messaging WebSocket Server
After=network.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/encrypted-messaging/server/websocket
ExecStart=/usr/bin/php /var/www/encrypted-messaging/server/websocket/server.php
Restart=always

[Install]
WantedBy=multi-user.target
```

Start:
```bash
sudo systemctl daemon-reload
sudo systemctl enable websocket-messaging
sudo systemctl start websocket-messaging
```

## Nginx Configuration

### Proxy WebSocket connections

```nginx
server {
    listen 80;
    server_name yourdomain.com;

    # Regular HTTP traffic
    location / {
        root /var/www/your-app;
        index index.html;
    }

    # API endpoints
    location /api {
        alias /var/www/encrypted-messaging/server/api;

        location ~ \.php$ {
            include fastcgi_params;
            fastcgi_pass unix:/var/run/php/php7.4-fpm.sock;
            fastcgi_param SCRIPT_FILENAME $request_filename;
        }
    }

    # WebSocket proxy
    location /ws {
        proxy_pass http://localhost:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host $host;
    }
}
```

Client configuration:
```javascript
const config = {
    apiBaseUrl: 'https://yourdomain.com/api',
    wsUrl: 'wss://yourdomain.com/ws'  // Note: wss for secure
};
```

## Apache Configuration

### Enable WebSocket proxy

```apache
<VirtualHost *:80>
    ServerName yourdomain.com
    DocumentRoot /var/www/your-app

    # Enable proxy modules
    # a2enmod proxy proxy_http proxy_wstunnel

    # API endpoints
    Alias /api /var/www/encrypted-messaging/server/api
    <Directory /var/www/encrypted-messaging/server/api>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # WebSocket proxy
    ProxyPass /ws ws://localhost:8080/
    ProxyPassReverse /ws ws://localhost:8080/
</VirtualHost>
```

## Database Migration for Existing Users

If you have existing users, you can migrate them:

```sql
-- Add columns to your existing users table
ALTER TABLE your_users ADD COLUMN public_key_sign TEXT;
ALTER TABLE your_users ADD COLUMN public_key_encrypt TEXT;

-- Or create a linking table
CREATE TABLE messaging_user_keys (
    user_id INT,
    messaging_user_id INT,
    FOREIGN KEY (user_id) REFERENCES your_users(id),
    FOREIGN KEY (messaging_user_id) REFERENCES users(id)
);
```

## Performance Optimization

### Enable OpCache
```ini
; php.ini
opcache.enable=1
opcache.memory_consumption=128
opcache.max_accelerated_files=10000
```

### Use Redis for Sessions (Optional)
```php
// Modify WebSocketSession.php to use Redis instead of MySQL
$redis = new Redis();
$redis->connect('127.0.0.1', 6379);
```

### Database Indexes
Already included in schema.sql, but verify:
```sql
SHOW INDEX FROM messages;
SHOW INDEX FROM users;
```

## Security Hardening

### Content Security Policy
```html
<meta http-equiv="Content-Security-Policy"
      content="default-src 'self';
               script-src 'self' https://cdn.jsdelivr.net;
               connect-src 'self' wss://yourdomain.com;">
```

### Rate Limiting (Nginx)
```nginx
http {
    limit_req_zone $binary_remote_addr zone=api:10m rate=10r/s;

    server {
        location /api {
            limit_req zone=api burst=20;
        }
    }
}
```

## Monitoring

### Log WebSocket connections
```php
// In server/websocket/server.php
error_log("New connection from " . $clientIp);
error_log("User {$userId} authenticated");
```

### Monitor API usage
```php
// Add to server/api/common.php
function logApiCall($endpoint, $userId) {
    error_log("API: {$endpoint} by user {$userId}");
}
```

## Testing Integration

```javascript
// Test full flow
async function testMessaging() {
    const client = new MessagingClient({...});

    // Register
    await client.register('testuser', 'test@example.com', 'password123');

    // Login
    await client.login('testuser', 'password123');

    // Check connection
    console.log('Connected:', client.isConnected());

    // Send message
    await client.sendMessage(2, 'Hello from test!');

    console.log('Integration test passed!');
}

testMessaging().catch(console.error);
```

---

For more help, see README.md or check the source code comments.
