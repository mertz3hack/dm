# 🔒 Encrypted Zero-Trust Direct Messaging Platform

A complete end-to-end encrypted messaging platform built with PHP and JavaScript that can be easily integrated into existing web applications. Features zero-trust architecture where all encryption/decryption happens client-side.

## ✨ Features

### Core Features
- ✅ **End-to-End Encryption (E2EE)** - All messages encrypted with libsodium
- ✅ **Zero-Trust Architecture** - Server never sees plaintext
- ✅ **Real-time Messaging** - Native PHP WebSocket implementation
- ✅ **File Sharing** - Encrypted file attachments (up to 30MB)
- ✅ **Contact Management** - Add, accept, block contacts
- ✅ **User Authentication** - Secure JWT-based auth
- ✅ **Typing Indicators** - Real-time typing status
- ✅ **Read Receipts** - Message read tracking
- ✅ **Presence System** - Online/offline/away status
- ✅ **Message History** - Encrypted message storage
- ✅ **User Search** - Find and connect with users
- ✅ **Digital Signatures** - Message authenticity verification
- ✅ **Key Rotation** - Forward secrecy support

### Security Features
- X25519 key exchange for encryption
- Ed25519 digital signatures
- Argon2ID password hashing
- Rate limiting
- Audit logging
- File integrity verification (SHA-256)

## 📁 Project Structure

```
encrypted-messaging/
├── server/
│   ├── api/
│   │   ├── auth.php          # Authentication endpoints
│   │   ├── messages.php      # Messaging endpoints
│   │   ├── contacts.php      # Contact management
│   │   ├── files.php         # File upload/download
│   │   ├── keys.php          # Public key exchange
│   │   └── common.php        # Shared utilities
│   ├── classes/
│   │   ├── Database.php      # Database wrapper
│   │   ├── User.php          # User management
│   │   ├── Message.php       # Message handling
│   │   ├── Contact.php       # Contact management
│   │   ├── FileHandler.php   # File operations
│   │   └── WebSocketSession.php
│   ├── config/
│   │   ├── config.php        # General config
│   │   └── database.php      # Database config
│   ├── websocket/
│   │   └── server.php        # WebSocket server
│   └── schema.sql            # Database schema
├── client/
│   ├── js/
│   │   ├── encryption.js     # E2EE module
│   │   ├── websocket-client.js
│   │   ├── messaging.js      # Main client
│   │   └── ui.js             # UI controller
│   ├── css/
│   │   └── messaging.css     # Styling
│   └── index.html            # Demo page
└── README.md
```

## 🚀 Installation

### Prerequisites
- PHP 7.2+ (with Sodium extension enabled)
- MySQL 5.7+ or MariaDB 10.2+
- Web server (Apache/Nginx)
- Modern browser with WebSocket support

### Step 1: Database Setup

```bash
# Create database and import schema
mysql -u root -p < server/schema.sql
```

### Step 2: Configure Database

Edit `server/config/database.php`:

```php
return [
    'host' => 'localhost',
    'port' => '3306',
    'database' => 'encrypted_messaging',
    'username' => 'your_db_user',
    'password' => 'your_db_password',
];
```

### Step 3: Configure Application

Edit `server/config/config.php`:

```php
return [
    'websocket' => [
        'host' => '0.0.0.0',
        'port' => 8080,
    ],
    'security' => [
        'jwt_secret' => 'CHANGE_THIS_TO_RANDOM_STRING',
        // ... other settings
    ],
];
```

### Step 4: Start WebSocket Server

```bash
php server/websocket/server.php
```

The WebSocket server will start on port 8080 (or your configured port).

### Step 5: Configure Web Server

For Apache, create a `.htaccess` file or configure your virtual host:

```apache
<Directory /path/to/encrypted-messaging/server/api>
    Options Indexes FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

For Nginx:

```nginx
location /api {
    try_files $uri $uri/ /index.php?$query_string;
}
```

### Step 6: Update Client Configuration

Edit `client/index.html` or your integration file:

```javascript
const config = {
    apiBaseUrl: 'http://your-domain.com/encrypted-messaging/server/api',
    wsUrl: 'ws://your-domain.com:8080'
};
```

## 🔧 Integration into Existing Applications

### Simple Integration

1. **Include the required files in your HTML:**

```html
<!-- Load libsodium -->
<script src="https://cdn.jsdelivr.net/npm/libsodium-wrappers@0.7.11/dist/browsers/sodium.js"></script>

<!-- Load messaging platform -->
<link rel="stylesheet" href="path/to/encrypted-messaging/client/css/messaging.css">
<script src="path/to/encrypted-messaging/client/js/encryption.js"></script>
<script src="path/to/encrypted-messaging/client/js/websocket-client.js"></script>
<script src="path/to/encrypted-messaging/client/js/messaging.js"></script>
<script src="path/to/encrypted-messaging/client/js/ui.js"></script>
```

2. **Add a container div:**

```html
<div id="messaging-app"></div>
```

3. **Initialize the platform:**

```javascript
const config = {
    apiBaseUrl: 'http://your-domain.com/api',
    wsUrl: 'ws://your-domain.com:8080'
};

const messagingClient = new MessagingClient(config);
const messagingUI = new MessagingUI('messaging-app', messagingClient);
```

### Custom Integration (No UI)

If you want to use your own UI:

```javascript
// Initialize client without UI
const client = new MessagingClient(config);
await client.init();

// Register user
await client.register('username', 'email@example.com', 'password');

// Login
await client.login('username', 'password');

// Send message
await client.sendMessage(recipientUserId, 'Hello, encrypted world!');

// Listen for messages
client.on('message', (data) => {
    console.log('Received:', data.message);
    // Handle message in your UI
});
```

### API-Only Integration

You can also use just the API endpoints without the JavaScript client:

```javascript
// Register
fetch('http://your-domain.com/api/auth.php?action=register', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
        username: 'user',
        email: 'user@example.com',
        password: 'password',
        publicKeySign: 'base64_encoded_key',
        publicKeyEncrypt: 'base64_encoded_key'
    })
});

// Login
fetch('http://your-domain.com/api/auth.php?action=login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
        username: 'user',
        password: 'password'
    })
});
```

## 📚 API Documentation

### Authentication

#### Register
```
POST /api/auth.php?action=register
Body: {
    username: string,
    email: string,
    password: string,
    publicKeySign: string (base64),
    publicKeyEncrypt: string (base64)
}
```

#### Login
```
POST /api/auth.php?action=login
Body: {
    username: string,
    password: string
}
Response: {
    token: string (JWT),
    user: object
}
```

### Messages

#### Send Message
```
POST /api/messages.php?action=send
Headers: Authorization: Bearer {token}
Body: {
    toUserId: int,
    encryptedContent: string (base64),
    encryptedKey: string (base64),
    nonce: string (base64),
    signature: string (base64, optional)
}
```

#### Get Conversation
```
GET /api/messages.php?action=conversation&contactId={id}&limit={n}&offset={n}
Headers: Authorization: Bearer {token}
```

### Contacts

#### Search Users
```
GET /api/contacts.php?action=search&q={query}
Headers: Authorization: Bearer {token}
```

#### Add Contact
```
POST /api/contacts.php?action=add
Headers: Authorization: Bearer {token}
Body: { contactId: int }
```

#### Get Contacts
```
GET /api/contacts.php?action=list
Headers: Authorization: Bearer {token}
```

### Files

#### Upload File
```
POST /api/files.php?action=upload
Headers: Authorization: Bearer {token}
Body: {
    messageId: int,
    encryptedFilename: string,
    encryptedData: string (base64),
    nonce: string (base64),
    mimeType: string
}
```

#### Download File
```
GET /api/files.php?action=download&fileId={id}
Headers: Authorization: Bearer {token}
```

## 🔌 WebSocket Events

### Client to Server

```javascript
// Authenticate
{ type: 'auth', token: 'jwt_token' }

// Send message
{
    type: 'message',
    toUserId: 123,
    encryptedContent: 'base64...',
    encryptedKey: 'base64...',
    nonce: 'base64...',
    signature: 'base64...'
}

// Typing indicator
{ type: 'typing', typingToUserId: 123, isTyping: true }

// Update status
{ type: 'status', status: 'online' }
```

### Server to Client

```javascript
// Message received
{
    type: 'message_received',
    message_id: 456,
    from_user_id: 123,
    encrypted_content: 'base64...',
    nonce: 'base64...',
    timestamp: '2024-01-01 12:00:00'
}

// Typing indicator
{ type: 'typing_indicator', user_id: 123, is_typing: true }

// Presence update
{ type: 'presence', user_id: 123, status: 'online' }
```

## 🔐 Security Considerations

### Encryption
- All messages are encrypted client-side using libsodium
- X25519 (Curve25519) for key exchange
- XSalsa20-Poly1305 for message encryption
- Ed25519 for digital signatures

### Best Practices
1. **Always use HTTPS** in production
2. **Use WSS** (WebSocket Secure) instead of WS
3. **Change the JWT secret** in config.php
4. **Use environment variables** for sensitive config
5. **Enable CORS** restrictions in production
6. **Implement rate limiting** at firewall level
7. **Regular key rotation** for forward secrecy
8. **Secure password storage** - users should use strong passwords

### Production Checklist
- [ ] Enable HTTPS/SSL
- [ ] Use WSS for WebSocket
- [ ] Change JWT secret to random string
- [ ] Set proper CORS origins
- [ ] Enable PHP error logging (disable display_errors)
- [ ] Set up database backups
- [ ] Configure firewall rules
- [ ] Implement IP-based rate limiting
- [ ] Set up monitoring and alerting
- [ ] Review file upload limits

## 🛠️ Development

### Running WebSocket Server in Background

```bash
# Using nohup
nohup php server/websocket/server.php > websocket.log 2>&1 &

# Using screen
screen -dmS websocket php server/websocket/server.php

# Using systemd (recommended for production)
# Create /etc/systemd/system/websocket-messaging.service
```

### Testing

```javascript
// Test encryption
const encryption = new EncryptedMessaging();
await encryption.init();
const keys = await encryption.generateKeyPairs();
console.log('Keys generated:', keys);

// Test message encryption
const encrypted = await encryption.encryptMessage(
    'Hello, World!',
    keys.publicKeyEncrypt
);
console.log('Encrypted:', encrypted);
```

## 📝 License

MIT License - Feel free to use in your projects

## 🤝 Contributing

Contributions welcome! Please ensure:
- Code follows existing style
- Security best practices are maintained
- Documentation is updated

## 🐛 Troubleshooting

### WebSocket won't connect
- Check if WebSocket server is running
- Verify firewall allows port 8080
- Check browser console for errors
- Ensure WebSocket URL is correct

### Database connection fails
- Verify database credentials in config/database.php
- Check if MySQL is running
- Ensure database exists

### Encryption errors
- Verify libsodium is loaded (check browser console)
- Clear browser cache and localStorage
- Check for HTTPS mixed content issues

### Messages not decrypting
- Verify both users have correct public keys
- Check if keys were rotated
- Ensure message wasn't corrupted

## 📞 Support

For issues and questions:
- Check the troubleshooting section
- Review API documentation
- Check browser console for errors
- Verify server logs

---

**Built with ❤️ for privacy and security**
