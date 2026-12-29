// Textures 100 % procédurales (aucun fichier image à télécharger).
import * as THREE from 'three';

function rng(seed) {
    let s = seed;
    return () => {
        s = (s * 16807) % 2147483647;
        return (s - 1) / 2147483646;
    };
}

function canvasTexture(size, draw, { repeat = [1, 1], color = true } = {}) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = size;
    draw(canvas.getContext('2d'), size, rng(size + 7));
    const texture = new THREE.CanvasTexture(canvas);
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.repeat.set(repeat[0], repeat[1]);
    texture.anisotropy = 8;
    if (color) texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

function speckle(ctx, size, random, count, alpha) {
    for (let i = 0; i < count; i++) {
        ctx.fillStyle = random() > 0.5 ? `rgba(255,255,255,${alpha})` : `rgba(0,0,0,${alpha})`;
        ctx.fillRect(random() * size, random() * size, 2, 2);
    }
}

function grain(ctx, x, y, w, h, random) {
    ctx.save();
    ctx.beginPath();
    ctx.rect(x, y, w, h);
    ctx.clip();
    for (let i = 0; i < 14; i++) {
        const gy = y + random() * h;
        ctx.strokeStyle = `rgba(30,14,4,${0.08 + random() * 0.2})`;
        ctx.lineWidth = 0.6 + random() * 1.6;
        ctx.beginPath();
        ctx.moveTo(x, gy);
        ctx.bezierCurveTo(x + w * 0.3, gy + random() * 8 - 4, x + w * 0.6, gy + random() * 8 - 4, x + w, gy + random() * 6 - 3);
        ctx.stroke();
    }
    ctx.restore();
}

export function woodFloor(repeat) {
    return canvasTexture(1024, (ctx, size, random) => {
        const rows = 10;
        const h = size / rows;
        for (let row = 0; row < rows; row++) {
            let x = -random() * 300;
            while (x < size) {
                const w = 260 + random() * 320;
                ctx.fillStyle = `hsl(${22 + random() * 8}, ${42 + random() * 14}%, ${22 + random() * 13}%)`;
                ctx.fillRect(x, row * h, w, h);
                grain(ctx, x, row * h, w, h, random);
                ctx.fillStyle = 'rgba(0,0,0,.55)';
                ctx.fillRect(x, row * h, 2, h);
                x += w;
            }
            ctx.fillStyle = 'rgba(0,0,0,.55)';
            ctx.fillRect(0, row * h, size, 2);
        }
    }, { repeat });
}

export function darkWood() {
    return canvasTexture(512, (ctx, size, random) => {
        ctx.fillStyle = '#4a2a17';
        ctx.fillRect(0, 0, size, size);
        for (let i = 0; i < 8; i++) grain(ctx, 0, (i * size) / 8, size, size / 8, random);
    });
}

export function brick(repeat) {
    return canvasTexture(512, (ctx, size, random) => {
        ctx.fillStyle = '#5d4a40';
        ctx.fillRect(0, 0, size, size);
        const bh = 32;
        const bw = 96;
        for (let row = 0; row * bh < size; row++) {
            for (let col = -1; col * bw < size; col++) {
                const x = col * bw + (row % 2) * (bw / 2);
                ctx.fillStyle = `hsl(${10 + random() * 12}, ${34 + random() * 16}%, ${22 + random() * 14}%)`;
                ctx.fillRect(x + 3, row * bh + 3, bw - 6, bh - 6);
            }
        }
        speckle(ctx, size, random, 5000, 0.09);
    }, { repeat });
}

export function plaster(base, repeat) {
    return canvasTexture(512, (ctx, size, random) => {
        ctx.fillStyle = base;
        ctx.fillRect(0, 0, size, size);
        speckle(ctx, size, random, 9000, 0.04);
    }, { repeat });
}

export function stoneTiles(repeat) {
    return canvasTexture(512, (ctx, size, random) => {
        ctx.fillStyle = '#3d3a37';
        ctx.fillRect(0, 0, size, size);
        const t = size / 4;
        for (let i = 0; i < 4; i++) {
            for (let j = 0; j < 4; j++) {
                ctx.fillStyle = `hsl(30, ${5 + random() * 8}%, ${36 + random() * 14}%)`;
                ctx.fillRect(i * t + 3, j * t + 3, t - 6, t - 6);
            }
        }
        speckle(ctx, size, random, 7000, 0.1);
    }, { repeat });
}

export function marble() {
    return canvasTexture(512, (ctx, size, random) => {
        ctx.fillStyle = '#ded8ce';
        ctx.fillRect(0, 0, size, size);
        for (let i = 0; i < 26; i++) {
            let x = random() * size;
            let y = random() * size;
            ctx.strokeStyle = `rgba(80,74,70,${0.1 + random() * 0.3})`;
            ctx.lineWidth = 0.5 + random() * 2.5;
            ctx.beginPath();
            ctx.moveTo(x, y);
            for (let k = 0; k < 9; k++) {
                x += random() * 80 - 25;
                y += random() * 60 - 30;
                ctx.lineTo(x, y);
            }
            ctx.stroke();
        }
    });
}

export function linen(repeat = [3, 3]) {
    return canvasTexture(256, (ctx, size, random) => {
        ctx.fillStyle = '#808080';
        ctx.fillRect(0, 0, size, size);
        for (let i = 0; i < size; i += 3) {
            ctx.fillStyle = `rgba(255,255,255,${random() * 0.35})`;
            ctx.fillRect(i, 0, 1, size);
            ctx.fillStyle = `rgba(0,0,0,${random() * 0.35})`;
            ctx.fillRect(0, i, size, 1);
        }
    }, { repeat, color: false });
}

export function rug(base, accent) {
    return canvasTexture(512, (ctx, size, random) => {
        ctx.fillStyle = base;
        ctx.fillRect(0, 0, size, size);
        ctx.strokeStyle = accent;
        [14, 34, 44].forEach((m, i) => {
            ctx.lineWidth = i === 1 ? 8 : 3;
            ctx.strokeRect(m, m, size - 2 * m, size - 2 * m);
        });
        ctx.lineWidth = 2;
        for (let x = 96; x < size - 60; x += 64) {
            for (let y = 96; y < size - 60; y += 64) {
                ctx.beginPath();
                ctx.moveTo(x, y - 20);
                ctx.lineTo(x + 20, y);
                ctx.lineTo(x, y + 20);
                ctx.lineTo(x - 20, y);
                ctx.closePath();
                ctx.stroke();
            }
        }
        speckle(ctx, size, random, 12000, 0.12);
    });
}

/** Halo radial doux (lumières au sol, ombres de contact, flammes). */
export function glow(rgb = '255,255,255') {
    return canvasTexture(128, (ctx, size) => {
        const g = ctx.createRadialGradient(64, 64, 0, 64, 64, 64);
        g.addColorStop(0, `rgba(${rgb},1)`);
        g.addColorStop(0.45, `rgba(${rgb},.45)`);
        g.addColorStop(1, `rgba(${rgb},0)`);
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, size, size);
    });
}

export function eveningSky() {
    return canvasTexture(256, (ctx, size, random) => {
        const g = ctx.createLinearGradient(0, 0, 0, size);
        g.addColorStop(0, '#16213f');
        g.addColorStop(0.65, '#59497a');
        g.addColorStop(1, '#d9825a');
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, size, size);
        ctx.fillStyle = '#141422';
        for (let x = 0; x < size; x += 24) {
            const h = 30 + random() * 70;
            ctx.fillRect(x, size - h, 22, h);
            ctx.save();
            ctx.fillStyle = '#ffc875';
            for (let k = 0; k < 6; k++) ctx.fillRect(x + 3 + random() * 14, size - random() * h, 3, 4);
            ctx.restore();
        }
    });
}

export function label(title, subtitle) {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 112;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = 'rgba(16,11,9,.82)';
    ctx.beginPath();
    ctx.roundRect(4, 4, 248, 104, 30);
    ctx.fill();
    ctx.strokeStyle = 'rgba(232,190,110,.8)';
    ctx.lineWidth = 3;
    ctx.stroke();
    ctx.textAlign = 'center';
    ctx.fillStyle = '#fff3dc';
    ctx.font = 'bold 44px Georgia, serif';
    ctx.fillText(title, 128, 54);
    ctx.fillStyle = '#d9b878';
    ctx.font = '28px system-ui, sans-serif';
    ctx.fillText(subtitle, 128, 92);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}
