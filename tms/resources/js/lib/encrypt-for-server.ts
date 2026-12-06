/**
 * Encrypts a secret (NAS or export password) for the host with its public key (`request-key.pem`,
 * RSA 3072): RSA-OAEP with SHA-256 (MGF1 SHA-256), as `openssl pkeyutl -decrypt` reads it on the
 * host. The web server only ever receives the base64 of the encrypted block.
 */
export class EncryptionUnavailable extends Error {}

function pemBody(pem: string): ArrayBuffer {
    const base64 = pem.replace(/-----(BEGIN|END) PUBLIC KEY-----/g, '').replace(/\s+/g, '');
    const bytes = Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
    return bytes.buffer;
}

export async function encryptForServer(pem: string, secret: string): Promise<string> {
    // WebCrypto exists only on a secure page (https or localhost).
    if (!window.isSecureContext || !window.crypto?.subtle) {
        throw new EncryptionUnavailable();
    }
    const key = await window.crypto.subtle.importKey('spki', pemBody(pem), { name: 'RSA-OAEP', hash: 'SHA-256' }, false, ['encrypt']);
    const encrypted = new Uint8Array(await window.crypto.subtle.encrypt({ name: 'RSA-OAEP' }, key, new TextEncoder().encode(secret)));
    let binary = '';
    encrypted.forEach((b) => (binary += String.fromCharCode(b)));
    return btoa(binary);
}
