/**
 * Audio Call UI Component
 * Standalone UI for audio/video calling
 * Can be integrated independently of messaging UI
 */

class AudioCallUI {
    constructor(containerIdOrElement, callClient) {
        this.container = typeof containerIdOrElement === 'string'
            ? document.getElementById(containerIdOrElement)
            : containerIdOrElement;

        this.callClient = callClient;
        this.currentCallData = null;
        this.callTimer = null;
        this.callDuration = 0;

        this.init();
    }

    /**
     * Initialize UI
     */
    init() {
        this.render();
        this.setupEventListeners();
        this.setupCallClientHandlers();
    }

    /**
     * Render call UI overlay
     */
    render() {
        const callUI = document.createElement('div');
        callUI.id = 'audio-call-overlay';
        callUI.className = 'audio-call-overlay hidden';
        callUI.innerHTML = `
            <!-- Incoming Call Screen -->
            <div id="incoming-call" class="call-screen hidden">
                <div class="call-container">
                    <div class="caller-info">
                        <div class="caller-avatar"></div>
                        <h2 class="caller-name">Incoming Call</h2>
                        <p class="call-type">Audio Call</p>
                    </div>

                    <div class="call-actions">
                        <button id="answer-call-btn" class="call-btn answer">
                            <span class="icon">📞</span>
                            <span>Answer</span>
                        </button>
                        <button id="reject-call-btn" class="call-btn reject">
                            <span class="icon">✕</span>
                            <span>Decline</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Active Call Screen -->
            <div id="active-call" class="call-screen hidden">
                <div class="call-container">
                    <div class="call-header">
                        <div class="contact-info">
                            <div class="contact-avatar"></div>
                            <div>
                                <h3 class="contact-name"></h3>
                                <p class="call-status">Connecting...</p>
                            </div>
                        </div>
                    </div>

                    <div class="call-timer">
                        <span id="call-duration">00:00</span>
                    </div>

                    <div class="call-controls">
                        <button id="mute-btn" class="control-btn" title="Mute">
                            <span class="icon">🎤</span>
                        </button>
                        <button id="speaker-btn" class="control-btn" title="Speaker">
                            <span class="icon">🔊</span>
                        </button>
                        <button id="end-call-btn" class="control-btn end-call" title="End Call">
                            <span class="icon">📞</span>
                        </button>
                    </div>

                    <!-- Hidden audio element for remote stream -->
                    <audio id="remote-audio" autoplay></audio>
                </div>
            </div>

            <!-- Call Button (can be toggled) -->
            <div id="call-trigger" class="call-trigger hidden">
                <button id="start-call-btn" class="call-trigger-btn">
                    <span class="icon">📞</span>
                </button>
            </div>
        `;

        this.container.appendChild(callUI);
        this.overlay = callUI;
    }

    /**
     * Setup event listeners
     */
    setupEventListeners() {
        // Answer call
        document.getElementById('answer-call-btn').addEventListener('click', () => {
            this.answerCall();
        });

        // Reject call
        document.getElementById('reject-call-btn').addEventListener('click', () => {
            this.rejectCall();
        });

        // End call
        document.getElementById('end-call-btn').addEventListener('click', () => {
            this.endCall();
        });

        // Mute
        document.getElementById('mute-btn').addEventListener('click', () => {
            this.toggleMute();
        });

        // Start call button
        document.getElementById('start-call-btn').addEventListener('click', () => {
            this.showContactPicker();
        });
    }

    /**
     * Setup call client event handlers
     */
    setupCallClientHandlers() {
        this.callClient.on('incoming_call', (data) => this.showIncomingCall(data));
        this.callClient.on('call_connected', () => this.onCallConnected());
        this.callClient.on('call_ended', (data) => this.onCallEnded(data));
        this.callClient.on('call_error', (data) => this.onCallError(data));
        this.callClient.on('remote_stream', (stream) => this.onRemoteStream(stream));
        this.callClient.on('local_stream', (stream) => this.onLocalStream(stream));
    }

    /**
     * Show incoming call screen
     */
    showIncomingCall(data) {
        this.currentCallData = data;

        // Show overlay
        this.overlay.classList.remove('hidden');

        // Hide other screens
        document.getElementById('active-call').classList.add('hidden');

        // Show incoming call screen
        const incomingScreen = document.getElementById('incoming-call');
        incomingScreen.classList.remove('hidden');

        // Set caller info
        const callerName = incomingScreen.querySelector('.caller-name');
        const callerAvatar = incomingScreen.querySelector('.caller-avatar');
        const callType = incomingScreen.querySelector('.call-type');

        callerName.textContent = data.callerUsername;
        callerAvatar.textContent = data.callerUsername.charAt(0).toUpperCase();
        callType.textContent = data.callType === 'video' ? 'Video Call' : 'Audio Call';

        // Play ringtone
        this.playRingtone();
    }

    /**
     * Show active call screen
     */
    showActiveCall() {
        // Hide other screens
        document.getElementById('incoming-call').classList.add('hidden');

        // Show active call screen
        const activeScreen = document.getElementById('active-call');
        activeScreen.classList.remove('hidden');

        // Set contact info
        if (this.currentCallData) {
            const contactName = activeScreen.querySelector('.contact-name');
            const contactAvatar = activeScreen.querySelector('.contact-avatar');

            const name = this.currentCallData.callerUsername || this.currentCallData.calleeName || 'Unknown';
            contactName.textContent = name;
            contactAvatar.textContent = name.charAt(0).toUpperCase();
        }

        // Show overlay
        this.overlay.classList.remove('hidden');

        // Stop ringtone
        this.stopRingtone();
    }

    /**
     * Hide call UI
     */
    hideCallUI() {
        this.overlay.classList.add('hidden');
        document.getElementById('incoming-call').classList.add('hidden');
        document.getElementById('active-call').classList.add('hidden');

        this.currentCallData = null;
        this.stopCallTimer();
        this.stopRingtone();
    }

    /**
     * Answer incoming call
     */
    async answerCall() {
        if (!this.currentCallData) return;

        try {
            await this.callClient.answerCall(this.currentCallData.callId);
            this.showActiveCall();
        } catch (error) {
            console.error('Failed to answer call:', error);
            alert('Failed to answer call: ' + error.message);
            this.hideCallUI();
        }
    }

    /**
     * Reject incoming call
     */
    async rejectCall() {
        if (!this.currentCallData) return;

        await this.callClient.rejectCall(this.currentCallData.callId);
        this.hideCallUI();
    }

    /**
     * End active call
     */
    async endCall() {
        await this.callClient.endCall();
        this.hideCallUI();
    }

    /**
     * Start a call to a user
     */
    async startCall(userId, userName, callType = 'audio') {
        try {
            this.currentCallData = {
                calleeId: userId,
                calleeName: userName,
                callType: callType
            };

            await this.callClient.startCall(userId, callType);
            this.showActiveCall();

            // Update status
            this.updateCallStatus('Calling...');
        } catch (error) {
            console.error('Failed to start call:', error);
            alert('Failed to start call: ' + error.message);
            this.hideCallUI();
        }
    }

    /**
     * Toggle mute
     */
    toggleMute() {
        const isMuted = this.callClient.toggleMute();
        const muteBtn = document.getElementById('mute-btn');

        if (isMuted) {
            muteBtn.classList.add('muted');
            muteBtn.querySelector('.icon').textContent = '🔇';
        } else {
            muteBtn.classList.remove('muted');
            muteBtn.querySelector('.icon').textContent = '🎤';
        }
    }

    /**
     * Call connected handler
     */
    onCallConnected() {
        this.updateCallStatus('Connected');
        this.startCallTimer();
    }

    /**
     * Call ended handler
     */
    onCallEnded(data) {
        console.log('Call ended:', data);
        this.hideCallUI();
    }

    /**
     * Call error handler
     */
    onCallError(data) {
        console.error('Call error:', data);
        alert('Call error: ' + data.message);
        this.hideCallUI();
    }

    /**
     * Remote stream handler
     */
    onRemoteStream(stream) {
        const remoteAudio = document.getElementById('remote-audio');
        remoteAudio.srcObject = stream;
    }

    /**
     * Local stream handler
     */
    onLocalStream(stream) {
        console.log('Local stream started');
    }

    /**
     * Update call status text
     */
    updateCallStatus(status) {
        const statusEl = document.querySelector('.call-status');
        if (statusEl) {
            statusEl.textContent = status;
        }
    }

    /**
     * Start call timer
     */
    startCallTimer() {
        this.callDuration = 0;
        this.updateCallDuration();

        this.callTimer = setInterval(() => {
            this.callDuration++;
            this.updateCallDuration();
        }, 1000);
    }

    /**
     * Stop call timer
     */
    stopCallTimer() {
        if (this.callTimer) {
            clearInterval(this.callTimer);
            this.callTimer = null;
        }
        this.callDuration = 0;
    }

    /**
     * Update call duration display
     */
    updateCallDuration() {
        const minutes = Math.floor(this.callDuration / 60);
        const seconds = this.callDuration % 60;
        const formatted = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;

        const durationEl = document.getElementById('call-duration');
        if (durationEl) {
            durationEl.textContent = formatted;
        }
    }

    /**
     * Play ringtone
     */
    playRingtone() {
        // You can add custom ringtone here
        // For now, we'll use a simple beep or rely on browser notifications
        console.log('Playing ringtone...');
    }

    /**
     * Stop ringtone
     */
    stopRingtone() {
        console.log('Stopping ringtone...');
    }

    /**
     * Show contact picker for initiating call
     */
    showContactPicker() {
        // This should be implemented based on your app's contact list
        // For now, just log
        console.log('Show contact picker for call');
    }

    /**
     * Show call button
     */
    showCallButton() {
        document.getElementById('call-trigger').classList.remove('hidden');
    }

    /**
     * Hide call button
     */
    hideCallButton() {
        document.getElementById('call-trigger').classList.add('hidden');
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = AudioCallUI;
}
