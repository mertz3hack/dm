/**
 * WebRTC Audio Call Module
 * Standalone audio/video calling using WebRTC
 * Can be used independently or integrated with messaging platform
 */

class AudioCallClient {
    constructor(config) {
        this.config = {
            apiBaseUrl: config.apiBaseUrl || 'http://localhost/encrypted-messaging/server/api',
            wsUrl: config.wsUrl || 'ws://localhost:8080',
            iceServers: config.iceServers || [],
            ...config
        };

        this.ws = null;
        this.authToken = null;
        this.currentUser = null;
        this.activeCall = null;
        this.peerConnection = null;
        this.localStream = null;
        this.remoteStream = null;
        this.callId = null;
        this.isInitiator = false;

        // Event handlers
        this.eventHandlers = {
            incoming_call: [],
            call_connected: [],
            call_ended: [],
            call_error: [],
            remote_stream: [],
            local_stream: []
        };

        // Audio constraints
        this.mediaConstraints = {
            audio: {
                echoCancellation: true,
                noiseSuppression: true,
                autoGainControl: true
            },
            video: false
        };
    }

    /**
     * Initialize the call client
     */
    async init(authToken, currentUser) {
        this.authToken = authToken;
        this.currentUser = currentUser;

        // Load ICE servers from server
        await this.loadICEServers();

        console.log('Audio call client initialized');
    }

    /**
     * Load ICE servers configuration
     */
    async loadICEServers() {
        try {
            const response = await this.apiCall('/calls.php?action=ice_servers', 'GET');
            if (response.success && response.ice_servers) {
                this.config.iceServers = response.ice_servers;
            }
        } catch (error) {
            console.warn('Failed to load ICE servers, using defaults');
        }

        // Ensure we have at least one STUN server
        if (this.config.iceServers.length === 0) {
            this.config.iceServers = [
                { urls: 'stun:stun.l.google.com:19302' }
            ];
        }
    }

    /**
     * Set WebSocket connection
     */
    setWebSocket(ws) {
        this.ws = ws;
        this.setupWebSocketHandlers();
    }

    /**
     * Setup WebSocket event handlers for call signaling
     */
    setupWebSocketHandlers() {
        if (!this.ws) return;

        this.ws.on('incoming_call', (data) => this.handleIncomingCall(data));
        this.ws.on('call_answered', (data) => this.handleCallAnswered(data));
        this.ws.on('call_rejected', (data) => this.handleCallRejected(data));
        this.ws.on('call_ended', (data) => this.handleCallEnded(data));
        this.ws.on('call_signal', (data) => this.handleSignal(data));
    }

    /**
     * Start a call to another user
     */
    async startCall(userId, callType = 'audio') {
        try {
            // Check if already in a call
            if (this.activeCall) {
                throw new Error('Already in a call');
            }

            // Update media constraints for video calls
            if (callType === 'video') {
                this.mediaConstraints.video = true;
            }

            // Get local media stream
            this.localStream = await navigator.mediaDevices.getUserMedia(this.mediaConstraints);
            this.trigger('local_stream', this.localStream);

            // Create peer connection
            this.createPeerConnection();

            // Add local stream to peer connection
            this.localStream.getTracks().forEach(track => {
                this.peerConnection.addTrack(track, this.localStream);
            });

            // Initiate call via WebSocket
            this.isInitiator = true;
            this.ws.send({
                type: 'call_initiate',
                calleeId: userId,
                callType: callType
            });

            console.log('Call initiated to user:', userId);
        } catch (error) {
            console.error('Failed to start call:', error);
            this.trigger('call_error', { message: error.message });
            this.cleanup();
        }
    }

    /**
     * Answer an incoming call
     */
    async answerCall(callId) {
        try {
            // Get local media stream
            this.localStream = await navigator.mediaDevices.getUserMedia(this.mediaConstraints);
            this.trigger('local_stream', this.localStream);

            // Create peer connection
            this.createPeerConnection();

            // Add local stream to peer connection
            this.localStream.getTracks().forEach(track => {
                this.peerConnection.addTrack(track, this.localStream);
            });

            // Answer call via WebSocket
            this.callId = callId;
            this.isInitiator = false;

            this.ws.send({
                type: 'call_answer',
                callId: callId
            });

            console.log('Call answered:', callId);
        } catch (error) {
            console.error('Failed to answer call:', error);
            this.trigger('call_error', { message: error.message });
            await this.rejectCall(callId);
        }
    }

    /**
     * Reject an incoming call
     */
    async rejectCall(callId) {
        this.ws.send({
            type: 'call_reject',
            callId: callId
        });

        this.cleanup();
    }

    /**
     * End active call
     */
    async endCall(reason = 'normal') {
        if (!this.callId) {
            return;
        }

        this.ws.send({
            type: 'call_end',
            callId: this.callId,
            endReason: reason
        });

        this.cleanup();
    }

    /**
     * Create WebRTC peer connection
     */
    createPeerConnection() {
        const configuration = {
            iceServers: this.config.iceServers
        };

        this.peerConnection = new RTCPeerConnection(configuration);

        // Handle ICE candidates
        this.peerConnection.onicecandidate = (event) => {
            if (event.candidate) {
                this.sendSignal('ice_candidate', {
                    candidate: event.candidate
                });
            }
        };

        // Handle remote stream
        this.peerConnection.ontrack = (event) => {
            this.remoteStream = event.streams[0];
            this.trigger('remote_stream', this.remoteStream);
        };

        // Handle connection state changes
        this.peerConnection.onconnectionstatechange = () => {
            console.log('Connection state:', this.peerConnection.connectionState);

            switch (this.peerConnection.connectionState) {
                case 'connected':
                    this.trigger('call_connected');
                    break;
                case 'disconnected':
                case 'failed':
                case 'closed':
                    this.handleCallEnded({ call_id: this.callId, end_reason: 'network_failure' });
                    break;
            }
        };

        // Create offer if initiator
        if (this.isInitiator) {
            this.createOffer();
        }
    }

    /**
     * Create WebRTC offer
     */
    async createOffer() {
        try {
            const offer = await this.peerConnection.createOffer();
            await this.peerConnection.setLocalDescription(offer);

            this.sendSignal('offer', {
                sdp: offer.sdp,
                type: offer.type
            });
        } catch (error) {
            console.error('Failed to create offer:', error);
            this.trigger('call_error', { message: 'Failed to create call' });
        }
    }

    /**
     * Create WebRTC answer
     */
    async createAnswer() {
        try {
            const answer = await this.peerConnection.createAnswer();
            await this.peerConnection.setLocalDescription(answer);

            this.sendSignal('answer', {
                sdp: answer.sdp,
                type: answer.type
            });
        } catch (error) {
            console.error('Failed to create answer:', error);
            this.trigger('call_error', { message: 'Failed to answer call' });
        }
    }

    /**
     * Send signaling data
     */
    sendSignal(signalType, signalData) {
        if (!this.callId || !this.activeCall) {
            console.warn('Cannot send signal: no active call');
            return;
        }

        const toUserId = (this.activeCall.caller_id == this.currentUser.id)
            ? this.activeCall.callee_id
            : this.activeCall.caller_id;

        this.ws.send({
            type: 'call_signal',
            callId: this.callId,
            toUserId: toUserId,
            signalType: signalType,
            signalData: signalData
        });
    }

    /**
     * Handle incoming call notification
     */
    handleIncomingCall(data) {
        this.activeCall = {
            caller_id: data.caller_id,
            callee_id: this.currentUser.id,
            call_type: data.call_type
        };
        this.callId = data.call_id;

        this.trigger('incoming_call', {
            callId: data.call_id,
            callerId: data.caller_id,
            callerUsername: data.caller_username,
            callType: data.call_type
        });
    }

    /**
     * Handle call answered
     */
    async handleCallAnswered(data) {
        this.callId = data.call_id;
        console.log('Call answered');

        // If initiator, we need to wait for answer signal
        // The WebRTC connection will be established via signaling
    }

    /**
     * Handle call rejected
     */
    handleCallRejected(data) {
        console.log('Call rejected');
        this.trigger('call_ended', { reason: 'rejected' });
        this.cleanup();
    }

    /**
     * Handle call ended
     */
    handleCallEnded(data) {
        console.log('Call ended:', data.end_reason);
        this.trigger('call_ended', {
            reason: data.end_reason,
            duration: data.duration
        });
        this.cleanup();
    }

    /**
     * Handle WebRTC signaling
     */
    async handleSignal(data) {
        const signalType = data.signal_type;
        const signalData = data.signal_data;

        try {
            switch (signalType) {
                case 'offer':
                    await this.peerConnection.setRemoteDescription(
                        new RTCSessionDescription(signalData)
                    );
                    await this.createAnswer();
                    break;

                case 'answer':
                    await this.peerConnection.setRemoteDescription(
                        new RTCSessionDescription(signalData)
                    );
                    break;

                case 'ice_candidate':
                    await this.peerConnection.addIceCandidate(
                        new RTCIceCandidate(signalData.candidate)
                    );
                    break;
            }
        } catch (error) {
            console.error('Error handling signal:', error);
        }
    }

    /**
     * Mute/unmute microphone
     */
    toggleMute() {
        if (!this.localStream) return false;

        const audioTrack = this.localStream.getAudioTracks()[0];
        if (audioTrack) {
            audioTrack.enabled = !audioTrack.enabled;
            return !audioTrack.enabled; // Returns true if muted
        }
        return false;
    }

    /**
     * Check if currently muted
     */
    isMuted() {
        if (!this.localStream) return false;

        const audioTrack = this.localStream.getAudioTracks()[0];
        return audioTrack ? !audioTrack.enabled : false;
    }

    /**
     * Get call history
     */
    async getCallHistory(limit = 50, offset = 0) {
        const response = await this.apiCall(
            `/calls.php?action=history&limit=${limit}&offset=${offset}`,
            'GET'
        );
        return response.success ? response.calls : [];
    }

    /**
     * Get call statistics
     */
    async getCallStats() {
        const response = await this.apiCall('/calls.php?action=stats', 'GET');
        return response.success ? response.stats : null;
    }

    /**
     * Get call settings
     */
    async getSettings() {
        const response = await this.apiCall('/calls.php?action=settings', 'GET');
        return response.success ? response.settings : null;
    }

    /**
     * Update call settings
     */
    async updateSettings(settings) {
        const response = await this.apiCall('/calls.php?action=settings', 'POST', settings);
        return response.success;
    }

    /**
     * Block user from calling
     */
    async blockUser(userId) {
        const response = await this.apiCall('/calls.php?action=block', 'POST', {
            blockedUserId: userId
        });
        return response.success;
    }

    /**
     * Unblock user
     */
    async unblockUser(userId) {
        const response = await this.apiCall('/calls.php?action=unblock', 'POST', {
            blockedUserId: userId
        });
        return response.success;
    }

    /**
     * Cleanup call resources
     */
    cleanup() {
        // Stop local stream
        if (this.localStream) {
            this.localStream.getTracks().forEach(track => track.stop());
            this.localStream = null;
        }

        // Close peer connection
        if (this.peerConnection) {
            this.peerConnection.close();
            this.peerConnection = null;
        }

        // Reset state
        this.activeCall = null;
        this.callId = null;
        this.isInitiator = false;
        this.remoteStream = null;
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
     * Register event handler
     */
    on(event, handler) {
        if (this.eventHandlers[event]) {
            this.eventHandlers[event].push(handler);
        }
    }

    /**
     * Remove event handler
     */
    off(event, handler) {
        if (this.eventHandlers[event]) {
            const index = this.eventHandlers[event].indexOf(handler);
            if (index > -1) {
                this.eventHandlers[event].splice(index, 1);
            }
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
     * Get active call info
     */
    getActiveCall() {
        return this.activeCall;
    }

    /**
     * Check if in call
     */
    isInCall() {
        return this.activeCall !== null;
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = AudioCallClient;
}
