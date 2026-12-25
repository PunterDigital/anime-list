// Draws the picture that shared links show (card 6716): node scripts/share-picture.mjs
// Changed it? Give the file a new number here and in App\Support\ShareTags::PICTURE, since
// Discord, X and others keep the picture they saw at an address.
import { readFileSync } from 'node:fs'
import { chromium } from '@playwright/test'

const out = 'public/share/anitrack-3.jpg'
const shiori = readFileSync('resources/brand/shiori-share.jpg').toString('base64')

const html = `<style>
    * { box-sizing: border-box; margin: 0 }
    body { width: 1200px; height: 630px; overflow: hidden; position: relative; background: #030712 url(data:image/jpeg;base64,${shiori}) right top / cover; color: #f3f4f6; font-family: system-ui, sans-serif }
    main { position: absolute; left: 70px; top: 175px; width: 500px }
    h1 { font-size: 116px; line-height: 1; letter-spacing: -4px; color: #818cf8 }
    p { margin-top: 28px; font-size: 40px; line-height: 1.3; text-wrap: balance }
    small { display: block; margin-top: 32px; font-size: 28px; color: #9ca3af }
</style><main><h1>AniTrack</h1><p>Discover, track and manage your anime</p><small>anitrack.app</small></main>`

const browser = await chromium.launch({ executablePath: process.env.PW_EXE })
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } })
await page.setContent(html)
await page.screenshot({ path: out, type: 'jpeg', quality: 88 })
await browser.close()
