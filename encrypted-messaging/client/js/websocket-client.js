/**
 * WebSocket Client for Real-time Messaging
 * Handles connection, reconnection, and message routing
 */

class WebSocketClient {
    constructor(url, authToken) {
        this.url = url;
        this.authToken = authToken;
        this.ws = null;
        this.connected = false;
        this.authenticated = false;
        this.reconnectAttempts = 0;
        this.maxReconnectAttempts = 5;
        this.reconnectDelay = 1000;
        this.pingInterval = null;
        this.handlers = {
            message_received: [],
            message_sent: [],
            typing_indicator: [],
            read_receipt: [],
            presence: [],
            auth_success: [],
            error: [],
            connected: [],
            disconnected: []
        };
    }

    /**
     * Connect to WebSocket server
     */
    connect() {
        console.log('Connecting to WebSocket server...');

        this.ws = new WebSocket(this.url);

        this.ws.onopen = () => {
            console.log('WebSocket connected');
            this.connected = true;
            this.reconnectAttempts = 0;

            // Authenticate
            this.authenticate();

            // Start ping/pong
            this.startPing();

            // Trigger connected handlers
            this.trigger('connected');
        };

        this.ws.onmessage = (event) => {
            this.handleMessage(event.data);
        };

        this.ws.onerror = (error) => {
            console.error('WebSocket error:', error);
            this.trigger('error', { message: 'Connection error' });
        };

        this.ws.onclose = () => {
            console.log('WebSocket disconnected');
            this.connected = false;
            this.authenticated = false;

            // Clear ping interval
            if (this.pingInterval) {
                clearInterval(this.pingInterval);
                this.pingInterval = null;
            }

            // Trigger disconnected handlers
            this.trigger('disconnected');

            // Attempt to reconnect
            this.reconnect();
        };
    }

    /**
     * Authenticate with server
     */
    authenticate() {
        if (!this.connected) {
            console.error('Cannot authenticate: not connected');
            return;
        }

        this.send({
            type: 'auth',
            token: this.authToken
        });
    }

    /**
     * Reconnect to server
     */
    reconnect() {
        if (this.reconnectAttempts >= this.maxReconnectAttempts) {
            console.error('Max reconnection attempts reached');
            this.trigger('error', { message: 'Failed to reconnect' });
            return;
        }

        this.reconnectAttempts++;
        const delay = this.reconnectDelay * this.reconnectAttempts;

        console.log(`Reconnecting in ${delay}ms (attempt ${this.reconnectAttempts}/${this.maxReconnectAttempts})`);

        setTimeout(() => {
            this.connect();
        }, delay);
    }

    /**
     * Send message through WebSocket
     */
    send(data) {
        if (!this.connected || !this.ws) {
            console.error('Cannot send: not connected');
            return false;
        }

        try {
            this.ws.send(JSON.stringify(data));
            return true;
        } catch (error) {
            console.error('Failed to send message:', error);
            return false;
        }
    }

    /**
     * Send encrypted message
     */
    sendMessage(toUserId, encryptedContent, encryptedKey, nonce, signature = null, messageType = 'text') {
        return this.send({
            type: 'message',
            toUserId: toUserId,
            encryptedContent: encryptedContent,
            encryptedKey: encryptedKey,
            nonce: nonce,
            signature: signature,
            messageType: messageType
        });
    }

    /**
     * Send typing indicator
     */
    sendTypingIndicator(typingToUserId, isTyping) {
        return this.send({
            type: 'typing',
            typingToUserId: typingToUserId,
            isTyping: isTyping
        });
    }

    /**
     * Send read receipt
     */
    sendReadReceipt(messageId = null, contactId = null, senderId = null) {
        return this.send({
            type: 'read_receipt',
            messageId: messageId,
            contactId: contactId,
            senderId: senderId
        });
    }

    /**
     * Update user status
     */
    updateStatus(status) {
        return this.send({
            type: 'status',
            status: status
        });
    }

    /**
     * Handle incoming message
     */
    handleMessage(data) {
        try {
            const message = JSON.parse(data);

            switch (message.type) {
                case 'auth_success':
                    this.authenticated = true;
                    console.log('Authentication successful');
                    this.trigger('auth_success', message);
                    break;

                case 'message_received':
                    this.trigger('message_received', message);
                    break;

                case 'message_sent':
                    this.trigger('message_sent', message);
                    break;

                case 'typing_indicator':
                    this.trigger('typing_indicator', message);
                    break;

                case 'read_receipt':
                    this.trigger('read_receipt', message);
                    break;

                case 'presence':
                    this.trigger('presence', message);
                    break;

                case 'pong':
                    // Ping response received
                    break;

                case 'error':
                    console.error('Server error:', message.message);
                    this.trigger('error', message);
                    break;

                default:
                    console.warn('Unknown message type:', message.type);
            }
        } catch (error) {
            console.error('Failed to parse message:', error);
        }
    }

    /**
     * Start ping interval
     */
    startPing() {
        this.pingInterval = setInterval(() => {
            if (this.connected) {
                this.send({ type: 'ping' });
            }
        }, 30000); // Ping every 30 seconds
    }

    /**
     * Register event handler
     */
    on(event, handler) {
        if (this.handlers[event]) {
            this.handlers[event].push(handler);
        } else {
            console.warn(`Unknown event type: ${event}`);
        }
    }

    /**
     * Remove event handler
     */
    off(event, handler) {
        if (this.handlers[event]) {
            const index = this.handlers[event].indexOf(handler);
            if (index > -1) {
                this.handlers[event].splice(index, 1);
            }
        }
    }

    /**
     * Trigger event handlers
     */
    trigger(event, data = null) {
        if (this.handlers[event]) {
            this.handlers[event].forEach(handler => {
                try {
                    handler(data);
                } catch (error) {
                    console.error(`Error in ${event} handler:`, error);
                }
            });
        }
    }

    /**
     * Disconnect from server
     */
    disconnect() {
        if (this.ws) {
            this.ws.close();
            this.ws = null;
        }

        if (this.pingInterval) {
            clearInterval(this.pingInterval);
            this.pingInterval = null;
        }

        this.connected = false;
        this.authenticated = false;
        this.reconnectAttempts = this.maxReconnectAttempts; // Prevent auto-reconnect
    }

    /**
     * Get connection status
     */
    getStatus() {
        return {
            connected: this.connected,
            authenticated: this.authenticated,
            reconnectAttempts: this.reconnectAttempts
        };
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WebSocketClient;
}
