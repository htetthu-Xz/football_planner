export function temporaryPassword(): string {
    const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    const limit = Math.floor(256 / alphabet.length) * alphabet.length;
    const byte = new Uint8Array(1);
    let value: string;
    do {
        value = '';
        while (value.length < 8) {
            crypto.getRandomValues(byte);
            if (byte[0] < limit) value += alphabet[byte[0] % alphabet.length];
        }
    } while (!/[A-Za-z]/.test(value) || !/[2-9]/.test(value));
    return value;
}