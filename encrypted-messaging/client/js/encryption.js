/**
 * End-to-End Encryption Module
 * Uses libsodium.js for client-side encryption
 * Zero-trust: All encryption/decryption happens in the browser
 */

class EncryptedMessaging {
    constructor() {
        this.sodium = null;
        this.keyPair = null;
        this.signKeyPair = null;
        this.initialized = false;
    }

    /**
     * Initialize libsodium
     */
    async init() {
        if (this.initialized) {
            return;
        }

        // Load libsodium (assumes it's loaded via CDN or bundled)
        await window.sodium.ready;
        this.sodium = window.sodium;
        this.initialized = true;

        console.log('Encryption module initialized');
    }

    /**
     * Generate key pairs for new user
     */
    async generateKeyPairs() {
        await this.init();

        // Generate X25519 key pair for encryption
        this.keyPair = this.sodium.crypto_box_keypair();

        // Generate Ed25519 key pair for signing
        this.signKeyPair = this.sodium.crypto_sign_keypair();

        return {
            publicKeyEncrypt: this.sodium.to_base64(this.keyPair.publicKey),
            privateKeyEncrypt: this.sodium.to_base64(this.keyPair.privateKey),
            publicKeySign: this.sodium.to_base64(this.signKeyPair.publicKey),
            privateKeySign: this.sodium.to_base64(this.signKeyPair.privateKey)
        };
    }

    /**
     * Load existing key pairs from storage
     */
    async loadKeyPairs(publicKeyEncrypt, privateKeyEncrypt, publicKeySign, privateKeySign) {
        await this.init();

        this.keyPair = {
            publicKey: this.sodium.from_base64(publicKeyEncrypt),
            privateKey: this.sodium.from_base64(privateKeyEncrypt),
            keyType: 'x25519'
        };

        this.signKeyPair = {
            publicKey: this.sodium.from_base64(publicKeySign),
            privateKey: this.sodium.from_base64(privateKeySign),
            keyType: 'ed25519'
        };
    }

    /**
     * Encrypt a message for a recipient
     */
    async encryptMessage(message, recipientPublicKey) {
        await this.init();

        if (!this.keyPair) {
            throw new Error('Key pair not loaded');
        }

        // Convert recipient public key from base64
        const recipientPubKey = this.sodium.from_base64(recipientPublicKey);

        // Generate a random nonce
        const nonce = this.sodium.randombytes_buf(this.sodium.crypto_box_NONCEBYTES);

        // Encrypt the message
        const ciphertext = this.sodium.crypto_box_easy(
            message,
            nonce,
            recipientPubKey,
            this.keyPair.privateKey
        );

        return {
            encryptedContent: this.sodium.to_base64(ciphertext),
            nonce: this.sodium.to_base64(nonce)
        };
    }

    /**
     * Decrypt a message from a sender
     */
    async decryptMessage(encryptedContent, nonce, senderPublicKey) {
        await this.init();

        if (!this.keyPair) {
            throw new Error('Key pair not loaded');
        }

        try {
            // Convert from base64
            const ciphertext = this.sodium.from_base64(encryptedContent);
            const nonceBytes = this.sodium.from_base64(nonce);
            const senderPubKey = this.sodium.from_base64(senderPublicKey);

            // Decrypt the message
            const decrypted = this.sodium.crypto_box_open_easy(
                ciphertext,
                nonceBytes,
                senderPubKey,
                this.keyPair.privateKey
            );

            return this.sodium.to_string(decrypted);
        } catch (error) {
            console.error('Decryption failed:', error);
            throw new Error('Failed to decrypt message');
        }
    }

    /**
     * Sign a message
     */
    async signMessage(message) {
        await this.init();

        if (!this.signKeyPair) {
            throw new Error('Sign key pair not loaded');
        }

        const signature = this.sodium.crypto_sign_detached(
            message,
            this.signKeyPair.privateKey
        );

        return this.sodium.to_base64(signature);
    }

    /**
     * Verify a message signature
     */
    async verifySignature(message, signature, senderPublicKeySign) {
        await this.init();

        try {
            const sig = this.sodium.from_base64(signature);
            const pubKey = this.sodium.from_base64(senderPublicKeySign);

            return this.sodium.crypto_sign_verify_detached(sig, message, pubKey);
        } catch (error) {
            console.error('Signature verification failed:', error);
            return false;
        }
    }

    /**
     * Encrypt a file
     */
    async encryptFile(fileData, recipientPublicKey) {
        await this.init();

        // For files, use symmetric encryption with a random key
        const key = this.sodium.crypto_secretbox_keygen();
        const nonce = this.sodium.randombytes_buf(this.sodium.crypto_secretbox_NONCEBYTES);

        // Encrypt file with symmetric key
        const encryptedFile = this.sodium.crypto_secretbox_easy(fileData, nonce, key);

        // Encrypt the symmetric key with recipient's public key
        const recipientPubKey = this.sodium.from_base64(recipientPublicKey);
        const keyNonce = this.sodium.randombytes_buf(this.sodium.crypto_box_NONCEBYTES);
        const encryptedKey = this.sodium.crypto_box_easy(
            key,
            keyNonce,
            recipientPubKey,
            this.keyPair.privateKey
        );

        return {
            encryptedData: this.sodium.to_base64(encryptedFile),
            encryptedKey: this.sodium.to_base64(encryptedKey),
            nonce: this.sodium.to_base64(nonce),
            keyNonce: this.sodium.to_base64(keyNonce)
        };
    }

    /**
     * Decrypt a file
     */
    async decryptFile(encryptedData, encryptedKey, nonce, keyNonce, senderPublicKey) {
        await this.init();

        try {
            // Decrypt the symmetric key
            const senderPubKey = this.sodium.from_base64(senderPublicKey);
            const keyNonceBytes = this.sodium.from_base64(keyNonce);
            const encryptedKeyBytes = this.sodium.from_base64(encryptedKey);

            const key = this.sodium.crypto_box_open_easy(
                encryptedKeyBytes,
                keyNonceBytes,
                senderPubKey,
                this.keyPair.privateKey
            );

            // Decrypt the file
            const nonceBytes = this.sodium.from_base64(nonce);
            const encryptedFileBytes = this.sodium.from_base64(encryptedData);

            const decryptedFile = this.sodium.crypto_secretbox_open_easy(
                encryptedFileBytes,
                nonceBytes,
                key
            );

            return decryptedFile;
        } catch (error) {
            console.error('File decryption failed:', error);
            throw new Error('Failed to decrypt file');
        }
    }

    /**
     * Encrypt a filename
     */
    async encryptFilename(filename, recipientPublicKey) {
        return await this.encryptMessage(filename, recipientPublicKey);
    }

    /**
     * Decrypt a filename
     */
    async decryptFilename(encryptedFilename, nonce, senderPublicKey) {
        return await this.decryptMessage(encryptedFilename, nonce, senderPublicKey);
    }

    /**
     * Generate a hash of data
     */
    async hashData(data) {
        await this.init();

        const hash = this.sodium.crypto_generichash(32, data);
        return this.sodium.to_hex(hash);
    }

    /**
     * Securely store keys in browser storage (encrypted with password)
     */
    async storeKeys(password) {
        await this.init();

        if (!this.keyPair || !this.signKeyPair) {
            throw new Error('No keys to store');
        }

        // Derive key from password
        const salt = this.sodium.randombytes_buf(this.sodium.crypto_pwhash_SALTBYTES);
        const derivedKey = this.sodium.crypto_pwhash(
            this.sodium.crypto_secretbox_KEYBYTES,
            password,
            salt,
            this.sodium.crypto_pwhash_OPSLIMIT_INTERACTIVE,
            this.sodium.crypto_pwhash_MEMLIMIT_INTERACTIVE,
            this.sodium.crypto_pwhash_ALG_DEFAULT
        );

        // Encrypt private keys
        const nonce = this.sodium.randombytes_buf(this.sodium.crypto_secretbox_NONCEBYTES);
        const keysData = JSON.stringify({
            privateKeyEncrypt: this.sodium.to_base64(this.keyPair.privateKey),
            privateKeySign: this.sodium.to_base64(this.signKeyPair.privateKey)
        });

        const encrypted = this.sodium.crypto_secretbox_easy(keysData, nonce, derivedKey);

        const stored = {
            salt: this.sodium.to_base64(salt),
            nonce: this.sodium.to_base64(nonce),
            encrypted: this.sodium.to_base64(encrypted)
        };

        localStorage.setItem('encrypted_keys', JSON.stringify(stored));
    }

    /**
     * Retrieve keys from browser storage
     */
    async retrieveKeys(password) {
        await this.init();

        const stored = localStorage.getItem('encrypted_keys');
        if (!stored) {
            throw new Error('No stored keys found');
        }

        const data = JSON.parse(stored);

        // Derive key from password
        const salt = this.sodium.from_base64(data.salt);
        const derivedKey = this.sodium.crypto_pwhash(
            this.sodium.crypto_secretbox_KEYBYTES,
            password,
            salt,
            this.sodium.crypto_pwhash_OPSLIMIT_INTERACTIVE,
            this.sodium.crypto_pwhash_MEMLIMIT_INTERACTIVE,
            this.sodium.crypto_pwhash_ALG_DEFAULT
        );

        // Decrypt keys
        const nonce = this.sodium.from_base64(data.nonce);
        const encrypted = this.sodium.from_base64(data.encrypted);

        try {
            const decrypted = this.sodium.crypto_secretbox_open_easy(encrypted, nonce, derivedKey);
            const keys = JSON.parse(this.sodium.to_string(decrypted));

            return {
                privateKeyEncrypt: keys.privateKeyEncrypt,
                privateKeySign: keys.privateKeySign
            };
        } catch (error) {
            throw new Error('Invalid password');
        }
    }

    /**
     * Clear stored keys
     */
    clearStoredKeys() {
        localStorage.removeItem('encrypted_keys');
    }

    /**
     * Generate secure random string
     */
    async randomString(length = 32) {
        await this.init();
        const bytes = this.sodium.randombytes_buf(length);
        return this.sodium.to_base64(bytes);
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = EncryptedMessaging;
}
