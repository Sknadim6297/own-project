import QRCode from 'qrcode';

const quietZone = 4;
const modulePixels = 12;

function makeSymbol(url) {
    const options = { errorCorrectionLevel: 'H' };
    const smallest = QRCode.create(url, options);

    // Pick a centre that leaves finder, timing and alignment modules untouched.
    for (let version = smallest.version; version <= Math.min(smallest.version + 8, 40); version++) {
        const symbol = version === smallest.version ? smallest : QRCode.create(url, { ...options, version });
        const { size } = symbol.modules;
        const maximumBadge = Math.floor(Math.min(size * 0.27, (size + 2 * quietZone) * 0.25));
        const badgeSize = maximumBadge % 2 === 0 ? maximumBadge - 1 : maximumBadge;
        const start = (size - badgeSize) / 2;
        let available = true;

        for (let row = start; row < start + badgeSize && available; row++) {
            for (let column = start; column < start + badgeSize; column++) {
                if (symbol.modules.isReserved(row, column)) {
                    available = false;
                    break;
                }
            }
        }

        if (available) {
            return { symbol, badge: { start, size: badgeSize } };
        }
    }

    // Prefer an intact QR over putting the logo on a function pattern.
    return { symbol: smallest, badge: null };
}

export async function drawInviteQr(canvas, url) {
    const { symbol, badge } = makeSymbol(url);
    const width = (symbol.modules.size + 2 * quietZone) * modulePixels;
    const brandHeight = badge ? 0 : 3 * modulePixels;
    canvas.width = width;
    canvas.height = width + brandHeight;

    const context = canvas.getContext('2d');
    if (!context) throw new Error('Canvas is unavailable.');

    context.fillStyle = 'white';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#4a0a2a';
    for (let row = 0; row < symbol.modules.size; row++) {
        for (let column = 0; column < symbol.modules.size; column++) {
            if (symbol.modules.get(row, column)) {
                context.fillRect((column + quietZone) * modulePixels, (row + quietZone) * modulePixels, modulePixels, modulePixels);
            }
        }
    }

    let labelY = width + brandHeight / 2;
    let labelSize = modulePixels * 2;
    if (badge) {
        const offset = (badge.start + quietZone) * modulePixels;
        const size = badge.size * modulePixels;
        context.fillStyle = 'white';
        if (context.roundRect) {
            context.beginPath();
            context.roundRect(offset, offset, size, size, size / 4);
            context.fill();
        } else {
            context.fillRect(offset, offset, size, size);
        }
        labelY = width / 2;
        labelSize = Math.floor(size * 0.39);
    }

    context.fillStyle = '#9e1452';
    context.font = `700 ${labelSize}px Outfit, sans-serif`;
    context.textAlign = 'center';
    context.textBaseline = 'middle';
    context.fillText('Y1', width / 2, labelY);

    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Could not export QR image.')), 'image/png');
    });
}
