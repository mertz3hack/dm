# Quick Start Guide

Get the Encrypted Messaging Platform running in 5 minutes!

## Prerequisites Check

```bash
# Check PHP version (need 7.2+)
php -v

# Check if Sodium extension is enabled
php -m | grep sodium

# Check MySQL
mysql --version
```

If Sodium is not enabled:
```bash
# Ubuntu/Debian
sudo apt-get install php-sodium

# CentOS/RHEL
sudo yum install php-sodium

# Restart PHP
sudo service php7.4-fpm restart  # Adjust version
```

## Installation Steps

### 1. Database Setup (2 minutes)

```bash
# Login to MySQL
mysql -u root -p

# Create database and user
CREATE DATABASE encrypted_messaging;
CREATE USER 'msg_user'@'localhost' IDENTIFIED BY 'secure_password_here';
GRANT ALL PRIVILEGES ON encrypted_messaging.* TO 'msg_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;

# Import schema
mysql -u msg_user -p encrypted_messaging < server/schema.sql
```

### 2. Configure Application (1 minute)

Edit `server/config/database.php`:

```php
return [
    'host' => 'localhost',
    'database' => 'encrypted_messaging',
    'username' => 'msg_user',
    'password' => 'secure_password_here',
];
```

Edit `server/config/config.php`:

```php
'security' => [
    'jwt_secret' => 'REPLACE_WITH_RANDOM_STRING_HERE',  // Generate random!
],
```

Generate a random JWT secret:
```bash
php -r "echo bin2hex(random_bytes(32));"
```

### 3. Start WebSocket Server (30 seconds)

```bash
cd server/websocket
php server.php
```

You should see:
```
Encrypted Messaging WebSocket Server
====================================

Server started on 0.0.0.0:8080
Waiting for connections...
```

### 4. Configure Web Server (1 minute)

#### Option A: PHP Built-in Server (Development Only)

```bash
# In a new terminal, from project root
cd client
php -S localhost:8000
```

Then open: http://localhost:8000

Update `client/index.html`:
```javascript
const config = {
    apiBaseUrl: 'http://localhost:8000/server/api',  // Adjust path
    wsUrl: 'ws://localhost:8080'
};
```

#### Option B: Apache

Create `.htaccess` in `server/api/`:

```apache
Options +FollowSymLinks
RewriteEngine On

# Allow CORS
Header set Access-Control-Allow-Origin "*"
Header set Access-Control-Allow-Methods "GET, POST, OPTIONS"
Header set Access-Control-Allow-Headers "Content-Type, Authorization"
```

#### Option C: Nginx

Add to your site config:

```nginx
location /api {
    alias /path/to/encrypted-messaging/server/api;

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/var/run/php/php7.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $request_filename;
    }
}
```

### 5. Test It! (30 seconds)

Open the client page (e.g., `http://localhost:8000`)

1. Click "Register" tab
2. Enter username, email, password
3. Click "Register" button
4. Switch to "Login" tab
5. Enter credentials and login
6. You should see the messaging interface!

Open in another browser/incognito window and create another user to test messaging between users.

## Troubleshooting

### WebSocket Connection Failed

Check if server is running:
```bash
netstat -an | grep 8080
```

Test connection:
```bash
telnet localhost 8080
```

### Database Connection Failed

Test credentials:
```bash
mysql -u msg_user -p encrypted_messaging
```

Check PHP PDO:
```bash
php -m | grep pdo_mysql
```

### Can't Send Messages

Check browser console (F12) for errors.

Verify WebSocket is connected:
```javascript
// In browser console
console.log(messagingClient.isConnected());
```

### CORS Errors

Add to `server/api/common.php` (already included):
```php
header('Access-Control-Allow-Origin: *');
```

### Libsodium Not Loading

Check browser console. If CDN fails, download locally:
```bash
cd client/js
wget https://cdn.jsdelivr.net/npm/libsodium-wrappers@0.7.11/dist/browsers/sodium.js
```

Update HTML:
```html
<script src="js/sodium.js"></script>
```

## Production Checklist

Before deploying to production:

- [ ] Change JWT secret to random string
- [ ] Use HTTPS (not HTTP)
- [ ] Use WSS (not WS) for WebSocket
- [ ] Set specific CORS origins (not *)
- [ ] Disable PHP error display
- [ ] Enable error logging
- [ ] Set up database backups
- [ ] Use process manager for WebSocket (supervisor/systemd)
- [ ] Configure firewall
- [ ] Test on staging environment first

## Next Steps

- Read [INTEGRATION_GUIDE.md](INTEGRATION_GUIDE.md) for integration options
- Review [README.md](README.md) for full documentation
- Customize the UI by editing `client/css/messaging.css`
- Add custom features by extending the classes

## Quick Commands Reference

```bash
# Start WebSocket server
php server/websocket/server.php

# Test database connection
php -r "new PDO('mysql:host=localhost;dbname=encrypted_messaging', 'msg_user', 'password');"

# Check PHP extensions
php -m | grep -E 'sodium|pdo_mysql'

# Generate random secret
php -r "echo bin2hex(random_bytes(32));"

# View WebSocket connections
netstat -an | grep 8080

# Check PHP errors
tail -f /var/log/php_errors.log
```

## Getting Help

1. Check browser console (F12) for JavaScript errors
2. Check PHP error logs
3. Check WebSocket server output
4. Review the troubleshooting section above
5. Check README.md for detailed documentation

---

🎉 **You're all set!** Start building secure, encrypted messaging into your application.
