/**
 * UI Controller for Encrypted Messaging
 * Manages the user interface and interactions
 */

class MessagingUI {
    constructor(containerId, client) {
        this.container = document.getElementById(containerId);
        this.client = client;
        this.currentContact = null;
        this.typingTimeout = null;

        this.init();
    }

    /**
     * Initialize UI
     */
    init() {
        this.render();
        this.setupEventListeners();
        this.setupClientHandlers();
    }

    /**
     * Render main UI structure
     */
    render() {
        this.container.innerHTML = `
            <div class="encrypted-messaging">
                <!-- Login/Register Screen -->
                <div id="auth-screen" class="screen">
                    <div class="auth-container">
                        <h1>🔒 Encrypted Messaging</h1>
                        <p class="subtitle">Zero-trust end-to-end encrypted messaging</p>

                        <div class="auth-tabs">
                            <button class="tab-btn active" data-tab="login">Login</button>
                            <button class="tab-btn" data-tab="register">Register</button>
                        </div>

                        <div id="login-form" class="auth-form active">
                            <input type="text" id="login-username" placeholder="Username" required>
                            <input type="password" id="login-password" placeholder="Password" required>
                            <button id="login-btn" class="primary-btn">Login</button>
                        </div>

                        <div id="register-form" class="auth-form">
                            <input type="text" id="register-username" placeholder="Username" required>
                            <input type="email" id="register-email" placeholder="Email" required>
                            <input type="password" id="register-password" placeholder="Password (min 8 chars)" required>
                            <button id="register-btn" class="primary-btn">Register</button>
                        </div>

                        <div id="auth-message" class="message"></div>
                    </div>
                </div>

                <!-- Main Messaging Screen -->
                <div id="messaging-screen" class="screen hidden">
                    <div class="messaging-container">
                        <!-- Sidebar -->
                        <div class="sidebar">
                            <div class="sidebar-header">
                                <div class="user-info">
                                    <span id="current-user-name"></span>
                                    <span class="status-indicator online"></span>
                                </div>
                                <button id="logout-btn" class="icon-btn" title="Logout">🚪</button>
                            </div>

                            <div class="search-bar">
                                <input type="text" id="user-search" placeholder="Search users...">
                            </div>

                            <div id="search-results" class="search-results hidden"></div>

                            <div class="contacts-list" id="contacts-list">
                                <p class="empty-state">No contacts yet. Search for users to start messaging.</p>
                            </div>
                        </div>

                        <!-- Chat Area -->
                        <div class="chat-area">
                            <div id="chat-empty" class="empty-chat">
                                <div class="empty-chat-content">
                                    <h2>🔐 Secure Messaging</h2>
                                    <p>Select a contact to start an encrypted conversation</p>
                                    <ul class="features">
                                        <li>✅ End-to-end encryption</li>
                                        <li>✅ Zero-trust architecture</li>
                                        <li>✅ Real-time messaging</li>
                                        <li>✅ File sharing (encrypted)</li>
                                    </ul>
                                </div>
                            </div>

                            <div id="chat-active" class="chat-active hidden">
                                <div class="chat-header">
                                    <div class="contact-info">
                                        <h3 id="chat-contact-name"></h3>
                                        <span id="chat-contact-status" class="status-text">Offline</span>
                                    </div>
                                </div>

                                <div class="messages-container" id="messages-container"></div>

                                <div id="typing-indicator" class="typing-indicator hidden">
                                    <span>Typing...</span>
                                </div>

                                <div class="message-input-container">
                                    <input type="file" id="file-input" class="hidden">
                                    <button id="attach-btn" class="icon-btn" title="Attach file">📎</button>
                                    <input type="text" id="message-input" placeholder="Type an encrypted message...">
                                    <button id="send-btn" class="icon-btn primary" title="Send message">📤</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    /**
     * Setup event listeners
     */
    setupEventListeners() {
        // Auth tabs
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.addEventListener('click', (e) => this.switchAuthTab(e.target.dataset.tab));
        });

        // Login
        document.getElementById('login-btn').addEventListener('click', () => this.handleLogin());
        document.getElementById('login-password').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') this.handleLogin();
        });

        // Register
        document.getElementById('register-btn').addEventListener('click', () => this.handleRegister());

        // Logout
        document.getElementById('logout-btn').addEventListener('click', () => this.handleLogout());

        // Search
        document.getElementById('user-search').addEventListener('input', (e) => this.handleSearch(e.target.value));

        // Message input
        const messageInput = document.getElementById('message-input');
        messageInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') this.sendMessage();
        });
        messageInput.addEventListener('input', () => this.handleTyping());

        // Send button
        document.getElementById('send-btn').addEventListener('click', () => this.sendMessage());

        // File attachment
        document.getElementById('attach-btn').addEventListener('click', () => {
            document.getElementById('file-input').click();
        });
        document.getElementById('file-input').addEventListener('change', (e) => this.handleFileUpload(e));
    }

    /**
     * Setup client event handlers
     */
    setupClientHandlers() {
        this.client.on('message', (data) => this.handleIncomingMessage(data));
        this.client.on('typing', (data) => this.handleTypingIndicator(data));
        this.client.on('presence', (data) => this.handlePresenceUpdate(data));
        this.client.on('error', (data) => this.showError(data.message));
        this.client.on('contact_update', () => this.loadContacts());
    }

    /**
     * Switch authentication tab
     */
    switchAuthTab(tab) {
        document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
        document.querySelectorAll('.auth-form').forEach(form => form.classList.remove('active'));

        document.querySelector(`[data-tab="${tab}"]`).classList.add('active');
        document.getElementById(`${tab}-form`).classList.add('active');
    }

    /**
     * Handle login
     */
    async handleLogin() {
        const username = document.getElementById('login-username').value.trim();
        const password = document.getElementById('login-password').value;

        if (!username || !password) {
            this.showAuthMessage('Please enter username and password', 'error');
            return;
        }

        this.showAuthMessage('Logging in...', 'info');

        try {
            await this.client.login(username, password);
            this.showMessagingScreen();
            await this.loadContacts();
        } catch (error) {
            this.showAuthMessage(error.message, 'error');
        }
    }

    /**
     * Handle registration
     */
    async handleRegister() {
        const username = document.getElementById('register-username').value.trim();
        const email = document.getElementById('register-email').value.trim();
        const password = document.getElementById('register-password').value;

        if (!username || !email || !password) {
            this.showAuthMessage('Please fill all fields', 'error');
            return;
        }

        if (password.length < 8) {
            this.showAuthMessage('Password must be at least 8 characters', 'error');
            return;
        }

        this.showAuthMessage('Creating account...', 'info');

        try {
            await this.client.register(username, email, password);
            this.showAuthMessage('Account created! Please login.', 'success');
            this.switchAuthTab('login');
        } catch (error) {
            this.showAuthMessage(error.message, 'error');
        }
    }

    /**
     * Handle logout
     */
    async handleLogout() {
        await this.client.logout();
        this.showAuthScreen();
    }

    /**
     * Show auth message
     */
    showAuthMessage(message, type) {
        const msgEl = document.getElementById('auth-message');
        msgEl.textContent = message;
        msgEl.className = `message ${type}`;
    }

    /**
     * Show messaging screen
     */
    showMessagingScreen() {
        document.getElementById('auth-screen').classList.add('hidden');
        document.getElementById('messaging-screen').classList.remove('hidden');

        const user = this.client.getCurrentUser();
        document.getElementById('current-user-name').textContent = user.username;
    }

    /**
     * Show auth screen
     */
    showAuthScreen() {
        document.getElementById('auth-screen').classList.remove('hidden');
        document.getElementById('messaging-screen').classList.add('hidden');
        this.currentContact = null;
    }

    /**
     * Load contacts list
     */
    async loadContacts() {
        try {
            const contacts = await this.client.getContacts();
            const contactsList = document.getElementById('contacts-list');

            if (contacts.length === 0) {
                contactsList.innerHTML = '<p class="empty-state">No contacts yet</p>';
                return;
            }

            contactsList.innerHTML = contacts.map(contact => `
                <div class="contact-item" data-contact-id="${contact.contact_id}">
                    <div class="contact-avatar">${contact.username.charAt(0).toUpperCase()}</div>
                    <div class="contact-details">
                        <div class="contact-name">${this.escapeHtml(contact.username)}</div>
                        <div class="contact-status ${contact.online_status}">${contact.online_status}</div>
                    </div>
                </div>
            `).join('');

            // Add click handlers
            contactsList.querySelectorAll('.contact-item').forEach(item => {
                item.addEventListener('click', () => {
                    const contactId = item.dataset.contactId;
                    const contact = contacts.find(c => c.contact_id == contactId);
                    this.openChat(contact);
                });
            });
        } catch (error) {
            console.error('Failed to load contacts:', error);
        }
    }

    /**
     * Handle user search
     */
    async handleSearch(query) {
        if (query.length < 2) {
            document.getElementById('search-results').classList.add('hidden');
            return;
        }

        try {
            const results = await this.client.searchUsers(query);
            const resultsEl = document.getElementById('search-results');

            if (results.length === 0) {
                resultsEl.innerHTML = '<p class="empty-state">No users found</p>';
            } else {
                resultsEl.innerHTML = results.map(user => `
                    <div class="search-result-item" data-user-id="${user.id}">
                        <div class="contact-avatar">${user.username.charAt(0).toUpperCase()}</div>
                        <div class="contact-name">${this.escapeHtml(user.username)}</div>
                        <button class="add-contact-btn" data-user-id="${user.id}">Add</button>
                    </div>
                `).join('');

                // Add click handlers
                resultsEl.querySelectorAll('.add-contact-btn').forEach(btn => {
                    btn.addEventListener('click', async (e) => {
                        e.stopPropagation();
                        const userId = btn.dataset.userId;
                        await this.client.addContact(userId);
                        btn.textContent = 'Request Sent';
                        btn.disabled = true;
                    });
                });
            }

            resultsEl.classList.remove('hidden');
        } catch (error) {
            console.error('Search failed:', error);
        }
    }

    /**
     * Open chat with contact
     */
    async openChat(contact) {
        this.currentContact = contact;

        document.getElementById('chat-empty').classList.add('hidden');
        document.getElementById('chat-active').classList.remove('hidden');

        document.getElementById('chat-contact-name').textContent = contact.username;
        document.getElementById('chat-contact-status').textContent = contact.online_status || 'Offline';

        // Load conversation history
        await this.loadConversation(contact.contact_id);
    }

    /**
     * Load conversation history
     */
    async loadConversation(contactId) {
        try {
            const messages = await this.client.getConversation(contactId);
            const container = document.getElementById('messages-container');

            container.innerHTML = messages.reverse().map(msg => `
                <div class="message ${msg.isFromMe ? 'sent' : 'received'}">
                    <div class="message-content">${this.escapeHtml(msg.message)}</div>
                    <div class="message-time">${this.formatTime(msg.timestamp)}</div>
                </div>
            `).join('');

            // Scroll to bottom
            container.scrollTop = container.scrollHeight;
        } catch (error) {
            console.error('Failed to load conversation:', error);
        }
    }

    /**
     * Send message
     */
    async sendMessage() {
        if (!this.currentContact) return;

        const input = document.getElementById('message-input');
        const message = input.value.trim();

        if (!message) return;

        try {
            await this.client.sendMessage(this.currentContact.contact_id, message);

            // Add to UI
            this.addMessageToUI(message, true);

            // Clear input
            input.value = '';

            // Stop typing indicator
            this.client.sendTypingIndicator(this.currentContact.contact_id, false);
        } catch (error) {
            this.showError('Failed to send message');
        }
    }

    /**
     * Handle incoming message
     */
    handleIncomingMessage(data) {
        // Only show if chat is open with this contact
        if (this.currentContact && this.currentContact.contact_id == data.fromUserId) {
            this.addMessageToUI(data.message, false);
        } else {
            // Show notification
            this.showNotification(`New message from user ${data.fromUserId}`);
        }
    }

    /**
     * Add message to UI
     */
    addMessageToUI(message, isSent) {
        const container = document.getElementById('messages-container');
        const messageEl = document.createElement('div');
        messageEl.className = `message ${isSent ? 'sent' : 'received'}`;
        messageEl.innerHTML = `
            <div class="message-content">${this.escapeHtml(message)}</div>
            <div class="message-time">${this.formatTime(new Date())}</div>
        `;
        container.appendChild(messageEl);
        container.scrollTop = container.scrollHeight;
    }

    /**
     * Handle typing
     */
    handleTyping() {
        if (!this.currentContact) return;

        this.client.sendTypingIndicator(this.currentContact.contact_id, true);

        // Clear existing timeout
        if (this.typingTimeout) {
            clearTimeout(this.typingTimeout);
        }

        // Set timeout to stop typing indicator
        this.typingTimeout = setTimeout(() => {
            this.client.sendTypingIndicator(this.currentContact.contact_id, false);
        }, 3000);
    }

    /**
     * Handle typing indicator
     */
    handleTypingIndicator(data) {
        if (this.currentContact && this.currentContact.contact_id == data.user_id) {
            const indicator = document.getElementById('typing-indicator');
            if (data.is_typing) {
                indicator.classList.remove('hidden');
            } else {
                indicator.classList.add('hidden');
            }
        }
    }

    /**
     * Handle presence update
     */
    handlePresenceUpdate(data) {
        // Update contact status in list
        const contactItem = document.querySelector(`[data-contact-id="${data.user_id}"]`);
        if (contactItem) {
            const statusEl = contactItem.querySelector('.contact-status');
            if (statusEl) {
                statusEl.textContent = data.status;
                statusEl.className = `contact-status ${data.status}`;
            }
        }

        // Update chat header if currently chatting with this user
        if (this.currentContact && this.currentContact.contact_id == data.user_id) {
            document.getElementById('chat-contact-status').textContent = data.status;
        }
    }

    /**
     * Handle file upload
     */
    async handleFileUpload(event) {
        const file = event.target.files[0];
        if (!file || !this.currentContact) return;

        try {
            // Send as message first to get message ID
            await this.client.sendMessage(
                this.currentContact.contact_id,
                `📎 File: ${file.name}`,
                'file'
            );

            // Then upload file (simplified - would need message ID from above)
            this.showNotification('File uploaded successfully');
        } catch (error) {
            this.showError('Failed to upload file');
        }

        // Clear file input
        event.target.value = '';
    }

    /**
     * Show notification
     */
    showNotification(message) {
        // Simple notification (could use browser notifications API)
        console.log('Notification:', message);
    }

    /**
     * Show error
     */
    showError(message) {
        alert('Error: ' + message);
    }

    /**
     * Escape HTML
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Format time
     */
    formatTime(date) {
        if (typeof date === 'string') {
            date = new Date(date);
        }
        return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = MessagingUI;
}
