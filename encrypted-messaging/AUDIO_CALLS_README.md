# 📞 Audio/Video Call Module

A standalone WebRTC-based audio and video calling module that can be used independently or integrated with the encrypted messaging platform.

## Features

### Core Calling Features
- ✅ **Audio Calls** - High-quality peer-to-peer audio calling
- ✅ **Video Calls** - Video calling support (optional)
- ✅ **WebRTC** - Direct peer-to-peer connections
- ✅ **Real-time Signaling** - Via WebSocket for call setup
- ✅ **Call History** - Complete call log with timestamps and duration
- ✅ **Call Statistics** - Track total calls, duration, missed calls
- ✅ **Caller Blocking** - Block unwanted callers
- ✅ **Call Settings** - Per-user audio/video preferences

### Advanced Features
- ✅ **NAT Traversal** - STUN/TURN server support
- ✅ **Call Quality Metrics** - Monitor connection quality
- ✅ **Mute/Unmute** - Control audio during calls
- ✅ **Auto-answer** - Optional automatic call answering
- ✅ **Echo Cancellation** - Noise suppression and auto-gain control
- ✅ **Multiple ICE Servers** - Configurable STUN/TURN servers

## Architecture

The audio call module is **completely standalone** and consists of:

### Server-Side (PHP)
- **AudioCall.php** - Call session management
- **calls.php** - REST API endpoints
- **WebSocket Server** - Real-time call signaling (extended)
- **Database Schema** - Call history and settings

### Client-Side (JavaScript)
- **audio-call.js** - WebRTC client with call management
- **audio-call-ui.js** - UI components for calling interface
- **audio-call.css** - Styling for call UI

## Installation

### 1. Database Setup

Import the audio calls schema:

```bash
mysql -u your_user -p encrypted_messaging < server/audio-calls-schema.sql
```

This creates the following tables:
- `call_sessions` - Call history and status
- `call_signaling` - WebRTC signaling data
- `call_metrics` - Call quality metrics
- `call_settings` - User preferences
- `call_blocks` - Blocked callers
- `ice_servers` - STUN/TURN configuration

### 2. Server Configuration

The WebSocket server already includes call signaling support. Just restart it:

```bash
php server/websocket/server.php
```

### 3. Client Integration

#### Option A: Standalone Usage

```html
<!DOCTYPE html>
<html>
<head>
    <!-- Audio Call Styles -->
    <link rel="stylesheet" href="path/to/css/audio-call.css">
</head>
<body>
    <!-- Call UI Container -->
    <div id="call-container"></div>

    <!-- Scripts -->
    <script src="path/to/js/websocket-client.js"></script>
    <script src="path/to/js/audio-call.js"></script>
    <script src="path/to/js/audio-call-ui.js"></script>

    <script>
        // Initialize WebSocket
        const ws = new WebSocketClient('ws://localhost:8080', authToken);
        ws.connect();

        // Initialize call client
        const callClient = new AudioCallClient({
            apiBaseUrl: 'http://localhost/api',
            wsUrl: 'ws://localhost:8080'
        });
        await callClient.init(authToken, currentUser);
        callClient.setWebSocket(ws);

        // Initialize UI
        const callUI = new AudioCallUI('call-container', callClient);

        // Make a call
        callUI.startCall(userId, userName, 'audio');
    </script>
</body>
</html>
```

#### Option B: Integration with Messaging Platform

```javascript
// After messaging client is initialized
const messagingClient = new MessagingClient(config);
await messagingClient.login(username, password);

// Initialize audio calls
const callClient = new AudioCallClient(config);
await callClient.init(messagingClient.authToken, messagingClient.getCurrentUser());
callClient.setWebSocket(messagingClient.ws);

// Initialize call UI
const callUI = new AudioCallUI('call-container', callClient);

// Add call button to messaging UI
// User can click contact to start audio/video call
```

## Usage

### Making a Call

```javascript
// Start an audio call
await callUI.startCall(userId, userName, 'audio');

// Start a video call
await callUI.startCall(userId, userName, 'video');

// Or use the client directly
await callClient.startCall(userId, 'audio');
```

### Handling Incoming Calls

The UI automatically shows incoming call notifications. Programmatically:

```javascript
callClient.on('incoming_call', (data) => {
    console.log('Incoming call from:', data.callerUsername);
    // data: { callId, callerId, callerUsername, callType }

    // Answer
    // await callClient.answerCall(data.callId);

    // Or reject
    // await callClient.rejectCall(data.callId);
});
```

### Call Events

```javascript
// Call connected
callClient.on('call_connected', () => {
    console.log('Call connected!');
});

// Call ended
callClient.on('call_ended', (data) => {
    console.log('Call ended:', data.reason, data.duration);
});

// Remote audio/video stream
callClient.on('remote_stream', (stream) => {
    // Attach to audio/video element
    document.getElementById('remote-audio').srcObject = stream;
});

// Call error
callClient.on('call_error', (error) => {
    console.error('Call error:', error.message);
});
```

### Mute/Unmute

```javascript
// Toggle mute
const isMuted = callClient.toggleMute();

// Check mute status
if (callClient.isMuted()) {
    console.log('Microphone is muted');
}
```

### End Call

```javascript
await callClient.endCall('normal');
// Or: endCall('busy'), endCall('error'), etc.
```

## API Reference

### AudioCallClient

#### Constructor
```javascript
const callClient = new AudioCallClient({
    apiBaseUrl: 'http://localhost/api',
    wsUrl: 'ws://localhost:8080',
    iceServers: [] // Optional, loaded from server by default
});
```

#### Methods

**init(authToken, currentUser)**
- Initialize the call client with authentication

**setWebSocket(ws)**
- Set WebSocket connection for signaling

**startCall(userId, callType)**
- Start a call to another user
- `callType`: 'audio' or 'video'

**answerCall(callId)**
- Answer an incoming call

**rejectCall(callId)**
- Reject an incoming call

**endCall(reason)**
- End the active call

**toggleMute()**
- Mute/unmute microphone
- Returns: boolean (true if muted)

**isMuted()**
- Check if microphone is muted
- Returns: boolean

**getCallHistory(limit, offset)**
- Get call history
- Returns: Promise<Array>

**getCallStats()**
- Get call statistics
- Returns: Promise<Object>

**getSettings()**
- Get user call settings
- Returns: Promise<Object>

**updateSettings(settings)**
- Update call settings
- Returns: Promise<boolean>

**blockUser(userId)**
- Block user from calling
- Returns: Promise<boolean>

**unblockUser(userId)**
- Unblock user
- Returns: Promise<boolean>

#### Events

**on(event, handler)**
- Register event handler
- Events: 'incoming_call', 'call_connected', 'call_ended', 'call_error', 'remote_stream', 'local_stream'

### AudioCallUI

#### Constructor
```javascript
const callUI = new AudioCallUI('container-id', callClient);
// Or pass element directly:
const callUI = new AudioCallUI(document.getElementById('container'), callClient);
```

#### Methods

**startCall(userId, userName, callType)**
- Start a call with UI
- Shows calling screen automatically

**showCallButton()**
- Show floating call button

**hideCallButton()**
- Hide floating call button

## REST API Endpoints

### Initiate Call
```
POST /api/calls.php?action=initiate
Body: {
    calleeId: int,
    callType: 'audio'|'video'
}
Response: {
    success: true,
    call_id: int
}
```

### Answer Call
```
POST /api/calls.php?action=answer
Body: {
    callId: int
}
```

### Reject Call
```
POST /api/calls.php?action=reject
Body: {
    callId: int
}
```

### End Call
```
POST /api/calls.php?action=end
Body: {
    callId: int,
    endReason: string
}
```

### Get Call History
```
GET /api/calls.php?action=history&limit=50&offset=0
Response: {
    success: true,
    calls: [...]
}
```

### Get Call Statistics
```
GET /api/calls.php?action=stats
Response: {
    success: true,
    stats: {
        total_calls: int,
        outgoing_calls: int,
        incoming_calls: int,
        answered_calls: int,
        missed_calls: int,
        total_duration: int
    }
}
```

### Get/Update Settings
```
GET /api/calls.php?action=settings
POST /api/calls.php?action=settings
Body: {
    auto_answer: boolean,
    call_notifications: boolean,
    enable_echo_cancellation: boolean,
    enable_noise_suppression: boolean,
    enable_auto_gain_control: boolean
}
```

### Block/Unblock User
```
POST /api/calls.php?action=block
Body: { blockedUserId: int }

POST /api/calls.php?action=unblock
Body: { blockedUserId: int }
```

## WebSocket Signaling

### Client to Server

```javascript
// Initiate call
{
    type: 'call_initiate',
    calleeId: 123,
    callType: 'audio'
}

// Answer call
{
    type: 'call_answer',
    callId: 456
}

// Reject call
{
    type: 'call_reject',
    callId: 456
}

// End call
{
    type: 'call_end',
    callId: 456,
    endReason: 'normal'
}

// WebRTC signaling
{
    type: 'call_signal',
    callId: 456,
    toUserId: 123,
    signalType: 'offer'|'answer'|'ice_candidate',
    signalData: {...}
}
```

### Server to Client

```javascript
// Incoming call
{
    type: 'incoming_call',
    call_id: 456,
    caller_id: 123,
    caller_username: 'john',
    call_type: 'audio'
}

// Call answered
{
    type: 'call_answered',
    call_id: 456
}

// Call rejected
{
    type: 'call_rejected',
    call_id: 456
}

// Call ended
{
    type: 'call_ended',
    call_id: 456,
    duration: 120,
    end_reason: 'normal'
}

// WebRTC signal
{
    type: 'call_signal',
    call_id: 456,
    from_user_id: 123,
    signal_type: 'offer'|'answer'|'ice_candidate',
    signal_data: {...}
}
```

## STUN/TURN Configuration

### Adding ICE Servers

Via database:

```sql
INSERT INTO ice_servers (server_type, url, username, credential, priority, active)
VALUES ('turn', 'turn:turn.example.com:3478', 'username', 'password', 10, TRUE);
```

Via API (admin only):

```javascript
// You would need to create an admin API endpoint
// Or add directly to database as shown above
```

Default STUN servers (Google's public STUN) are automatically configured.

## Browser Support

- Chrome 56+
- Firefox 44+
- Safari 11+
- Edge 79+

Requires:
- WebRTC support
- getUserMedia API
- WebSocket support

## Security Considerations

### Call Privacy
- Peer-to-peer connections (P2P)
- Server only handles signaling
- No media passes through server (unless using TURN)
- Call history stored encrypted

### Best Practices
1. Use HTTPS for web pages
2. Use WSS (secure WebSocket)
3. Configure your own TURN server for production
4. Implement rate limiting on call initiation
5. Validate all call permissions server-side

## Troubleshooting

### Calls Not Connecting

**Check ICE servers:**
```javascript
const servers = await callClient.apiCall('/calls.php?action=ice_servers', 'GET');
console.log(servers);
```

**Check WebRTC connection state:**
```javascript
if (callClient.peerConnection) {
    console.log('Connection state:', callClient.peerConnection.connectionState);
    console.log('ICE state:', callClient.peerConnection.iceConnectionState);
}
```

### No Audio

- Check browser permissions for microphone
- Verify HTTPS is used (required for getUserMedia)
- Check if muted: `callClient.isMuted()`
- Check audio output device settings

### Firewall Issues

If calls don't connect behind NAT/firewall:
- Configure TURN server (not just STUN)
- Check UDP ports are open
- Verify TURN credentials are correct

## Performance

### Bandwidth Requirements

**Audio Only:**
- ~30-50 Kbps per direction
- Total: ~60-100 Kbps

**Video (720p):**
- ~500-1000 Kbps per direction
- Total: ~1-2 Mbps

### Scaling

For production with many users:
- Deploy dedicated TURN server(s)
- Use WebRTC SFU for multi-party calls
- Load balance WebSocket servers
- Consider using managed WebRTC services

## Examples

See `client/audio-call-demo.html` for a complete working example.

## License

MIT License - Same as main messaging platform

## Support

For issues specific to audio calls:
- Check browser console for errors
- Verify WebSocket connection is active
- Test with different browsers
- Check firewall/NAT settings

---

**Part of the Encrypted Messaging Platform**
Can be used standalone or integrated with the messaging system.
