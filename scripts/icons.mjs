// Makes every icon from resources/brand/shiori-icon.jpg (card 6722): node scripts/icons.mjs
// Shiori is AniTrack's mascot. Browsers keep icons for a long time, so a new face needs new
// file names: change `name` here and the links in app.blade.php, manifest.json and the headers.
import { readFileSync, writeFileSync } from 'node:fs'
import { chromium } from '@playwright/test'

const name = 'shiori'
const source = `data:image/jpeg;base64,${readFileSync('resources/brand/shiori-icon.jpg').toString('base64')}`

const browser = await chromium.launch({ executablePath: process.env.PW_EXE })
const page = await browser.newPage()

/** `round` cuts the corners off; `mask` leaves room for the shape a phone cuts out itself. */
async function draw(size, { round = false, mask = false, type = 'image/png' } = {}) {
    const url = await page.evaluate(async ({ source, size, round, mask, type }) => {
        const image = new Image()
        image.src = source
        await image.decode()
        const canvas = document.createElement('canvas')
        canvas.width = canvas.height = size
        const context = canvas.getContext('2d')
        context.imageSmoothingQuality = 'high'
        if (round) {
            context.beginPath()
            context.roundRect(0, 0, size, size, size * 0.2)
            context.clip()
        }
        // The picture's own background, from its top left corner, for the edges of `mask`.
        context.drawImage(image, 0, 0, 40, 40, 0, 0, size, size)
        const width = mask ? size * 0.8 : size
        context.drawImage(image, (size - width) / 2, size - width, width, width)
        return canvas.toDataURL(type, 0.85)
    }, { source, size, round, mask, type })
    return Buffer.from(url.split(',')[1], 'base64')
}

/** An .ico file is a small index with PNG files behind it. */
function ico(pictures) {
    const head = Buffer.alloc(6 + 16 * pictures.length)
    head.writeUInt16LE(1, 2)
    head.writeUInt16LE(pictures.length, 4)
    let offset = head.length
    pictures.forEach(({ size, data }, i) => {
        const at = 6 + 16 * i
        head.writeUInt8(size, at)
        head.writeUInt8(size, at + 1)
        head.writeUInt16LE(1, at + 4)
        head.writeUInt16LE(32, at + 6)
        head.writeUInt32LE(data.length, at + 8)
        head.writeUInt32LE(offset, at + 12)
        offset += data.length
    })
    return Buffer.concat([head, ...pictures.map(({ data }) => data)])
}

const small = await Promise.all([16, 32, 48].map(async (size) => ({ size, data: await draw(size, { round: true }) })))
writeFileSync('public/favicon.ico', ico(small))
writeFileSync(`public/icons/${name}-96.webp`, await draw(96, { type: 'image/webp' }))
// For emails: Outlook on Windows shows no WebP (card 9112).
writeFileSync(`public/icons/${name}-96.jpg`, await draw(96, { type: 'image/jpeg' }))
writeFileSync(`public/icons/${name}-180.png`, await draw(180))
writeFileSync(`public/icons/${name}-192.png`, await draw(192, { round: true }))
writeFileSync(`public/icons/${name}-512.png`, await draw(512, { round: true }))
writeFileSync(`public/icons/${name}-512-mask.png`, await draw(512, { mask: true }))
for (const size of [16, 32, 48, 128]) {
    writeFileSync(`chrome-extension/public/icons/icon-${size}.png`, await draw(size, { round: true }))
}
await browser.close()
