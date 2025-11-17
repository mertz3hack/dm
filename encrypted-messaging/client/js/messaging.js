/**
 * Main Messaging Module
 * Integrates encryption, WebSocket, and API communication
 */

class MessagingClient {
    constructor(config) {
        this.config = {
            apiBaseUrl: config.apiBaseUrl || 'http://localhost/encrypted-messaging/server/api',
            wsUrl: config.wsUrl || 'ws://localhost:8080',
            ...config
        };

        this.encryption = new EncryptedMessaging();
        this.ws = null;
        this.currentUser = null;
        this.authToken = null;
        this.contacts = new Map();
        this.conversations = new Map();
        this.eventHandlers = {
            message: [],
            typing: [],
            presence: [],
            contact_update: [],
            error: []
        };
    }

    /**
     * Initialize the messaging client
     */
    async init() {
        await this.encryption.init();
        console.log('Messaging client initialized');
    }

    /**
     * Register a new user
     */
    async register(username, email, password) {
        await this.init();

        // Generate key pairs
        const keys = await this.encryption.generateKeyPairs();

        // Register with server
        const response = await this.apiCall('/auth.php?action=register', 'POST', {
            username,
            email,
            password,
            publicKeySign: keys.publicKeySign,
            publicKeyEncrypt: keys.publicKeyEncrypt
        });

        if (response.success) {
            // Store private keys securely
            await this.encryption.loadKeyPairs(
                keys.publicKeyEncrypt,
                keys.privateKeyEncrypt,
                keys.publicKeySign,
                keys.privateKeySign
            );

            // Optionally store encrypted keys
            await this.encryption.storeKeys(password);

            return response;
        }

        throw new Error(response.error || 'Registration failed');
    }

    /**
     * Login user
     */
    async login(username, password) {
        await this.init();

        // Login
        const response = await this.apiCall('/auth.php?action=login', 'POST', {
            username,
            password
        });

        if (response.success) {
            this.authToken = response.token;
            this.currentUser = response.user;

            // Load user's private keys
            try {
                const keys = await this.encryption.retrieveKeys(password);
                await this.encryption.loadKeyPairs(
                    this.currentUser.public_key_encrypt,
                    keys.privateKeyEncrypt,
                    this.currentUser.public_key_sign,
                    keys.privateKeySign
                );
            } catch (error) {
                console.error('Failed to load stored keys:', error);
                throw new Error('Failed to decrypt stored keys. Please check your password.');
            }

            // Connect to WebSocket
            this.connectWebSocket();

            return response;
        }

        throw new Error(response.error || 'Login failed');
    }

    /**
     * Logout user
     */
    async logout() {
        // Disconnect WebSocket
        if (this.ws) {
            this.ws.disconnect();
            this.ws = null;
        }

        // Clear local data
        this.authToken = null;
        this.currentUser = null;
        this.contacts.clear();
        this.conversations.clear();

        // Notify server
        await this.apiCall('/auth.php?action=logout', 'POST', {});
    }

    /**
     * Connect to WebSocket server
     */
    connectWebSocket() {
        if (!this.authToken) {
            throw new Error('Not authenticated');
        }

        this.ws = new WebSocketClient(this.config.wsUrl, this.authToken);

        // Set up event handlers
        this.ws.on('message_received', async (data) => {
            await this.handleIncomingMessage(data);
        });

        this.ws.on('typing_indicator', (data) => {
            this.trigger('typing', data);
        });

        this.ws.on('presence', (data) => {
            this.trigger('presence', data);
        });

        this.ws.on('error', (data) => {
            this.trigger('error', data);
        });

        // Connect
        this.ws.connect();
    }

    /**
     * Send a message
     */
    async sendMessage(toUserId, messageText, messageType = 'text') {
        if (!this.currentUser) {
            throw new Error('Not authenticated');
        }

        // Get recipient's public key
        const recipientKeys = await this.getPublicKeys(toUserId);

        // Encrypt message
        const encrypted = await this.encryption.encryptMessage(
            messageText,
            recipientKeys.public_key_encrypt
        );

        // Sign message
        const signature = await this.encryption.signMessage(messageText);

        // For WebSocket (real-time)
        if (this.ws && this.ws.connected) {
            // Create encrypted key (we need to send the shared secret securely)
            // For simplicity, we'll use the nonce as the key identifier
            this.ws.sendMessage(
                toUserId,
                encrypted.encryptedContent,
                encrypted.nonce, // Using nonce as encrypted key for this implementation
                encrypted.nonce,
                signature,
                messageType
            );
        } else {
            // Fallback to API
            const response = await this.apiCall('/messages.php?action=send', 'POST', {
                toUserId,
                encryptedContent: encrypted.encryptedContent,
                encryptedKey: encrypted.nonce,
                nonce: encrypted.nonce,
                signature,
                messageType
            });

            return response;
        }
    }

    /**
     * Handle incoming message
     */
    async handleIncomingMessage(data) {
        try {
            // Get sender's public key
            const senderKeys = await this.getPublicKeys(data.from_user_id);

            // Decrypt message
            const decrypted = await this.encryption.decryptMessage(
                data.encrypted_content,
                data.nonce,
                senderKeys.public_key_encrypt
            );

            // Verify signature if present
            let verified = false;
            if (data.signature) {
                verified = await this.encryption.verifySignature(
                    decrypted,
                    data.signature,
                    senderKeys.public_key_sign
                );
            }

            // Trigger message event
            this.trigger('message', {
                messageId: data.message_id,
                fromUserId: data.from_user_id,
                message: decrypted,
                timestamp: data.timestamp,
                verified: verified,
                messageType: data.message_type
            });

            // Send read receipt
            if (this.ws && this.ws.connected) {
                this.ws.sendReadReceipt(data.message_id, null, data.from_user_id);
            }
        } catch (error) {
            console.error('Failed to handle incoming message:', error);
            this.trigger('error', { message: 'Failed to decrypt message' });
        }
    }

    /**
     * Get conversation history
     */
    async getConversation(contactId, limit = 50, offset = 0) {
        const response = await this.apiCall(
            `/messages.php?action=conversation&contactId=${contactId}&limit=${limit}&offset=${offset}`,
            'GET'
        );

        if (response.success) {
            // Decrypt messages
            const decryptedMessages = [];

            for (const msg of response.messages) {
                try {
                    const isFromMe = msg.from_user_id == this.currentUser.id;
                    const otherUserId = isFromMe ? msg.to_user_id : msg.from_user_id;
                    const otherUserKeys = await this.getPublicKeys(otherUserId);

                    const decrypted = await this.encryption.decryptMessage(
                        msg.encrypted_content,
                        msg.nonce,
                        otherUserKeys.public_key_encrypt
                    );

                    decryptedMessages.push({
                        id: msg.id,
                        fromUserId: msg.from_user_id,
                        toUserId: msg.to_user_id,
                        message: decrypted,
                        timestamp: msg.created_at,
                        readAt: msg.read_at,
                        isFromMe: isFromMe
                    });
                } catch (error) {
                    console.error('Failed to decrypt message:', error);
                }
            }

            return decryptedMessages;
        }

        throw new Error(response.error || 'Failed to get conversation');
    }

    /**
     * Send typing indicator
     */
    sendTypingIndicator(contactId, isTyping) {
        if (this.ws && this.ws.connected) {
            this.ws.sendTypingIndicator(contactId, isTyping);
        }
    }

    /**
     * Search users
     */
    async searchUsers(query) {
        const response = await this.apiCall(
            `/contacts.php?action=search&q=${encodeURIComponent(query)}`,
            'GET'
        );

        return response.success ? response.results : [];
    }

    /**
     * Add contact
     */
    async addContact(contactId) {
        const response = await this.apiCall('/contacts.php?action=add', 'POST', {
            contactId
        });

        if (response.success) {
            this.trigger('contact_update');
        }

        return response;
    }

    /**
     * Accept contact request
     */
    async acceptContact(contactId) {
        const response = await this.apiCall('/contacts.php?action=accept', 'POST', {
            contactId
        });

        if (response.success) {
            this.trigger('contact_update');
        }

        return response;
    }

    /**
     * Block contact
     */
    async blockContact(contactId) {
        const response = await this.apiCall('/contacts.php?action=block', 'POST', {
            contactId
        });

        if (response.success) {
            this.trigger('contact_update');
        }

        return response;
    }

    /**
     * Get contact list
     */
    async getContacts() {
        const response = await this.apiCall('/contacts.php?action=list', 'GET');
        return response.success ? response.contacts : [];
    }

    /**
     * Get public keys for a user
     */
    async getPublicKeys(userId) {
        // Check cache
        if (this.contacts.has(userId)) {
            return this.contacts.get(userId);
        }

        // Fetch from server
        const response = await this.apiCall(`/keys.php?action=get&userId=${userId}`, 'GET');

        if (response.success) {
            this.contacts.set(userId, response);
            return response;
        }

        throw new Error('Failed to get public keys');
    }

    /**
     * Upload encrypted file
     */
    async uploadFile(messageId, file, recipientPublicKey) {
        // Read file
        const fileData = await this.readFileAsArrayBuffer(file);

        // Encrypt filename
        const encryptedFilename = await this.encryption.encryptFilename(
            file.name,
            recipientPublicKey
        );

        // Encrypt file
        const encrypted = await this.encryption.encryptFile(
            new Uint8Array(fileData),
            recipientPublicKey
        );

        // Upload to server
        const response = await this.apiCall('/files.php?action=upload', 'POST', {
            messageId,
            encryptedFilename: encryptedFilename.encryptedContent,
            encryptedData: encrypted.encryptedData,
            nonce: encrypted.nonce,
            mimeType: file.type
        });

        return response;
    }

    /**
     * Download and decrypt file
     */
    async downloadFile(fileId, senderPublicKey) {
        const response = await this.apiCall(`/files.php?action=download&fileId=${fileId}`, 'GET');

        if (response.success) {
            const file = response.file;

            // Decrypt file
            const decrypted = await this.encryption.decryptFile(
                file.encrypted_data,
                file.encrypted_key || file.nonce,
                file.nonce,
                file.nonce,
                senderPublicKey
            );

            return {
                data: decrypted,
                mimeType: file.mime_type
            };
        }

        throw new Error('Failed to download file');
    }

    /**
     * Make API call
     */
    async apiCall(endpoint, method = 'GET', data = null) {
        const url = this.config.apiBaseUrl + endpoint;
        const options = {
            method,
            headers: {
                'Content-Type': 'application/json'
            }
        };

        if (this.authToken) {
            options.headers['Authorization'] = `Bearer ${this.authToken}`;
        }

        if (data && method !== 'GET') {
            options.body = JSON.stringify(data);
        }

        try {
            const response = await fetch(url, options);
            return await response.json();
        } catch (error) {
            console.error('API call failed:', error);
            throw new Error('Network error');
        }
    }

    /**
     * Read file as ArrayBuffer
     */
    readFileAsArrayBuffer(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = (e) => resolve(e.target.result);
            reader.onerror = reject;
            reader.readAsArrayBuffer(file);
        });
    }

    /**
     * Register event handler
     */
    on(event, handler) {
        if (this.eventHandlers[event]) {
            this.eventHandlers[event].push(handler);
        }
    }

    /**
     * Trigger event
     */
    trigger(event, data = null) {
        if (this.eventHandlers[event]) {
            this.eventHandlers[event].forEach(handler => {
                try {
                    handler(data);
                } catch (error) {
                    console.error(`Error in ${event} handler:`, error);
                }
            });
        }
    }

    /**
     * Get current user info
     */
    getCurrentUser() {
        return this.currentUser;
    }

    /**
     * Check if connected
     */
    isConnected() {
        return this.ws && this.ws.connected;
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = MessagingClient;
}
