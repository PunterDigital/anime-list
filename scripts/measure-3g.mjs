// Card 6402: how long the public entry pages take on slow 3G, and what they weigh.
//
//   node scripts/measure-3g.mjs                         the live site, 5 runs a page
//   node scripts/measure-3g.mjs --runs 1 --pages /,/top
//   node scripts/measure-3g.mjs --no-images             what the covers cost: AniList's pictures refused
//   node scripts/measure-3g.mjs --no-google             half the time: only the row without Google
//   node scripts/measure-3g.mjs --base http://127.0.0.1:8765 --anime kumo-e2e-show
//
// Every request goes through a small proxy in this file that behaves like a 400 kbps
// connection with a 400 ms round trip. Unlike DevTools' throttling, it also slows the
// connection set-up (DNS/TCP as one round trip, then the real TLS handshake), which is
// a large part of a first visit on 3G. Chrome runs as a phone with a CPU four times
// slower, with an empty cache every run. Each number is the middle one of the runs.
//
// read  the page's heading is on screen: server HTML and CSS have arrived
// use   Vue has mounted (the `anitrack:ready` mark in app.ts) and the main thread is free
//
// Each page is measured twice: without Google, and with Google's scripts downloading as
// they do for a visitor. Google's collection addresses are always refused, so a run
// never counts as a visit.
import http from 'node:http'
import net from 'node:net'
import zlib from 'node:zlib'
import { writeFileSync } from 'node:fs'
import { parseArgs } from 'node:util'
import { chromium, devices } from '@playwright/test'

const { values: opt } = parseArgs({
    options: {
        base: { type: 'string', default: 'https://anitrack.app' },
        anime: { type: 'string', default: 'bleach' },
        pages: { type: 'string' },
        runs: { type: 'string', default: '5' },
        kbps: { type: 'string', default: '400' },
        rtt: { type: 'string', default: '400' },
        cpu: { type: 'string', default: '4' },
        chrome: { type: 'string' },
        json: { type: 'string' },
        markdown: { type: 'string' },
        'no-google': { type: 'boolean', default: false },
        'no-images': { type: 'boolean', default: false },
    },
})
const runs = Number(opt.runs)
const rtt = Number(opt.rtt)
const bytesPerMs = (Number(opt.kbps) * 1000) / 8 / 1000
const pages = opt.pages
    ? opt.pages.split(',')
    : ['/', '/anime', `/anime/${opt.anime}`, '/seasonal', '/top', '/top/popular', '/schedule']

const GOOGLE = /(^|\.)(googletagmanager|google-analytics|googlesyndication|googleadservices|doubleclick|google|gstatic)\.[a-z.]+$/
const GOOGLE_SCRIPTS = /^www\.googletagmanager\.com$/

const IMAGES = /(^|\.)anilist\.co$/

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

/** One shared slow line: `send` hands each chunk over when the line would have carried it. */
function slowLine() {
    let freeAt = 0
    // Timers round to whole milliseconds, so two of them can fire in the wrong order: that cut
    // files short. Whichever fires, the oldest chunk goes first.
    const queue = []
    return (chunk, deliver) => {
        const start = Math.max(performance.now(), freeAt)
        freeAt = start + chunk.length / bytesPerMs
        queue.push(deliver)
        setTimeout(() => queue.shift()(), freeAt + rtt / 2 - performance.now())
    }
}

function pipeSlowly(from, to, line) {
    let waiting = 0
    from.on('data', (data) => {
        // Small pieces, so parallel downloads share the line instead of queueing whole files.
        for (let i = 0; i < data.length; i += 1400) {
            const piece = data.subarray(i, i + 1400)
            line(piece, () => {
                if (!to.destroyed) to.write(piece)
                waiting -= piece.length
                if (waiting < 32_768) from.resume()
            })
            waiting += piece.length
        }
        // Don't read ahead of the line: the server should feel the slow connection too.
        if (waiting >= 32_768) from.pause()
    })
    from.on('end', () => line(Buffer.alloc(0), () => to.end()))
    from.on('error', () => to.destroy())
    from.on('close', () => setTimeout(() => to.destroy(), rtt * 20).unref())
}

/** The proxy for one page load, with its own fresh line. */
async function startProxy(allowGoogle) {
    const down = slowLine()
    const up = slowLine()
    const sockets = new Set()
    const track = (socket) => {
        sockets.add(socket)
        socket.on('close', () => sockets.delete(socket))
        socket.on('error', () => {})
        return socket
    }
    const refused = (host) => (opt['no-images'] && IMAGES.test(host)) || GOOGLE.test(host) && !(allowGoogle && GOOGLE_SCRIPTS.test(host))

    const server = http.createServer(async (req, res) => {
        // Plain http: only a local test server. It doesn't compress, production does, so
        // text is compressed here to keep the two comparable.
        const url = new URL(req.url)
        if (refused(url.hostname)) return res.writeHead(403).end()
        await sleep(rtt)
        const body = []
        for await (const part of req) body.push(part)
        const upstream = http.request(url, { method: req.method, headers: req.headers }, (reply) => {
            const headers = { ...reply.headers }
            let body = reply
            if (/text|javascript|json|svg/.test(headers['content-type'] ?? '') && !headers['content-encoding']) {
                body = reply.pipe(zlib.createBrotliCompress({ params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 4 } }))
                headers['content-encoding'] = 'br'
                delete headers['content-length']
            }
            res.writeHead(reply.statusCode, headers)
            body.on('data', (data) => {
                for (let i = 0; i < data.length; i += 1400) {
                    const piece = data.subarray(i, i + 1400)
                    down(piece, () => res.write(piece))
                }
            })
            body.on('end', () => down(Buffer.alloc(0), () => res.end()))
        })
        upstream.on('error', () => res.destroy())
        setTimeout(() => upstream.end(Buffer.concat(body)), rtt / 2)
    })
    server.on('connection', track)
    server.on('connect', async (req, client) => {
        track(client)
        const [host, port] = req.url.split(':')
        if (refused(host)) return client.end('HTTP/1.1 403 Forbidden\r\n\r\n')
        const upstream = track(net.connect(Number(port) || 443, host))
        upstream.on('error', () => client.destroy())
        // The TCP handshake the visitor's phone would have waited for.
        await Promise.all([sleep(rtt), new Promise((resolve) => upstream.once('connect', resolve))])
        client.write('HTTP/1.1 200 Connection Established\r\n\r\n')
        pipeSlowly(upstream, client, down)
        pipeSlowly(client, upstream, up)
    })
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve))
    return {
        url: `http://127.0.0.1:${server.address().port}`,
        close: () => {
            for (const socket of sockets) socket.destroy()
            server.close()
        },
    }
}

/** Runs in the page before anything else. */
function watchPage() {
    const t = (window.__measure = { read: null, use: null })
    // Frames only start once the render-blocking CSS is in, so the first frame that
    // has the heading in its layout is the one that shows it.
    const frame = () => {
        // Any visible one: /anime has no h1, and its first h2 is hidden on phones.
        const headings = [...document.querySelectorAll('h1, main h2, main h3')]
        if (headings.some((heading) => heading.getBoundingClientRect().height > 0)) {
            requestAnimationFrame(() => { t.read = performance.now() })
        } else {
            requestAnimationFrame(frame)
        }
    }
    requestAnimationFrame(frame)
    // `__vue_app__` covers builds from before the mark existed. A timer can't fire
    // while mounting blocks the main thread, so this is also "the thread is free".
    const poll = setInterval(() => {
        const ready = performance.getEntriesByName('anitrack:ready')[0]
        if (ready || document.getElementById('app')?.__vue_app__) {
            t.use = performance.now()
            clearInterval(poll)
        }
    }, 20)
}

function kindOf(url, type, baseHost) {
    const { hostname } = new URL(url)
    if (GOOGLE.test(hostname)) return 'google'
    if (type === 'Document') return 'html'
    if (type === 'Stylesheet') return 'css'
    if (type === 'Image') return 'images'
    if (type === 'Script') return hostname === baseHost ? 'js' : 'other'
    return 'other'
}

async function measure(path, allowGoogle) {
    const proxy = await startProxy(allowGoogle)
    let browser
    try {
        browser = await chromium.launch({
            executablePath: opt.chrome,
            proxy: { server: proxy.url },
            // Playwright's own proxy setting still sends 127.0.0.1 direct.
            args: ['--proxy-bypass-list=<-loopback>'],
        })
        const context = await browser.newContext({ ...devices['Pixel 7'] })
        const page = await context.newPage()
        const cdp = await context.newCDPSession(page)
        const bytes = { html: 0, css: 0, js: 0, google: 0, images: 0, other: 0 }
        const files = { js: 0, images: 0 }
        const requests = new Map()
        const open = new Set()
        let lastActivity = performance.now()
        const touch = (change) => (e) => { open[change](e.requestId); lastActivity = performance.now() }
        const baseHost = new URL(opt.base).hostname
        cdp.on('Network.responseReceived', (e) => requests.set(e.requestId, kindOf(e.response.url, e.type, baseHost)))
        cdp.on('Network.loadingFinished', (e) => {
            const kind = requests.get(e.requestId)
            if (!kind) return
            bytes[kind] += e.encodedDataLength
            if (kind in files) files[kind]++
        })
        cdp.on('Network.requestWillBeSent', touch('add'))
        cdp.on('Network.loadingFinished', touch('delete'))
        cdp.on('Network.loadingFailed', touch('delete'))
        await cdp.send('Network.enable')
        await cdp.send('Emulation.setCPUThrottlingRate', { rate: Number(opt.cpu) })
        await page.addInitScript(watchPage)

        const response = await page.goto(new URL(path, opt.base).href, { waitUntil: 'commit', timeout: 60_000 })
        if (!response || response.status() !== 200) {
            throw new Error(`${path} answered ${response?.status()} (${await page.title()})`)
        }
        await page.waitForFunction(() => window.__measure.read && window.__measure.use, null, { timeout: 120_000 })
        await page.waitForLoadState('load', { timeout: 120_000 })
        // Late scripts, the banner and the covers on screen: until nothing has moved for 3 s.
        const giveUp = performance.now() + 60_000
        while ((open.size || performance.now() - lastActivity < 3_000) && performance.now() < giveUp) await sleep(250)
        const times = await page.evaluate(() => ({
            ...window.__measure,
            ttfb: performance.getEntriesByType('navigation')[0].responseStart,
            load: performance.getEntriesByType('navigation')[0].loadEventEnd,
        }))
        return { ...times, bytes, files }
    } finally {
        // An open proxy would keep the script running after an error.
        proxy.close()
        await browser?.close()
    }
}

const middle = (list) => [...list].sort((a, b) => a - b)[Math.floor(list.length / 2)]
const seconds = (ms) => (ms / 1000).toFixed(1)
const kb = (n) => Math.round(n / 1024)

// Stop here, not once per page, when the browser can't start (its build isn't installed).
await (await chromium.launch({ executablePath: opt.chrome })).close()

const results = []
for (const path of pages) {
    for (const google of opt['no-google'] ? [false] : [false, true]) {
        const samples = []
        try {
            for (let i = 0; i < runs; i++) {
                // One retry: a dropped connection is the network, not the page.
                samples.push(await measure(path, google).catch(() => measure(path, google)))
            }
        } catch (error) {
            console.error(`${path} ${google ? 'with' : 'without'} Google failed: ${error.message.split('\n')[0]}`)
            process.exitCode = 1
            continue
        }
        const pick = (get) => middle(samples.map(get))
        const row = {
            path,
            google,
            ttfb: pick((s) => s.ttfb),
            read: pick((s) => s.read),
            use: pick((s) => s.use),
            load: pick((s) => s.load),
            useRange: [Math.min(...samples.map((s) => s.use)), Math.max(...samples.map((s) => s.use))],
            jsFiles: pick((s) => s.files.js),
            imageFiles: pick((s) => s.files.images),
            bytes: Object.fromEntries(Object.keys(samples[0].bytes).map((k) => [k, pick((s) => s.bytes[k])])),
        }
        results.push(row)
        console.error(`${path} ${google ? 'with' : 'without'} Google: read ${seconds(row.read)} s, use ${seconds(row.use)} s`)
    }
}

const table = [
    `Base ${opt.base}, ${opt.kbps} kbps, ${opt.rtt} ms round trip, ${opt.cpu}x slower CPU, empty cache, middle of ${runs}${opt['no-images'] ? ', images refused' : ''}.`,
    '',
    '| Page | Google | First byte | Read | Use (min-max) | Loaded | HTML KB | CSS KB | JS KB (files) | Google KB | Images KB (files) |',
    '|---|---|---|---|---|---|---|---|---|---|---|',
    ...results.map((r) => `| ${r.path} | ${r.google ? 'yes' : 'no'} | ${seconds(r.ttfb)} s | ${seconds(r.read)} s | ${seconds(r.use)} s (${seconds(r.useRange[0])}-${seconds(r.useRange[1])}) | ${seconds(r.load)} s | ${kb(r.bytes.html)} | ${kb(r.bytes.css)} | ${kb(r.bytes.js)} (${r.jsFiles}) | ${kb(r.bytes.google)} | ${kb(r.bytes.images)} (${r.imageFiles}) |`),
    '',
].join('\n')
console.log(table)
if (opt.markdown) writeFileSync(opt.markdown, table)
if (opt.json) writeFileSync(opt.json, JSON.stringify({ options: opt, results }, null, 2))
