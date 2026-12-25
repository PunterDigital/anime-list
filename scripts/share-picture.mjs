// Draws the picture that shared links show (card 6716): node scripts/share-picture.mjs
// Changed it? Give the file a new number here and in App\Support\ShareTags::PICTURE, since
// Discord, X and others keep the picture they saw at an address.
import { chromium } from '@playwright/test'

const out = 'public/share/anitrack-1.png'
const cards = [
    ['#312e81', 660, 150, -8], ['#4338ca', 790, 105, -2], ['#6366f1', 925, 150, 5],
].map(([colour, x, y, turn]) => `<i style="background:${colour};left:${x}px;top:${y}px;transform:rotate(${turn}deg)"><b></b><u></u></i>`).join('')

const html = `<style>
    * { box-sizing: border-box; margin: 0 }
    body { width: 1200px; height: 630px; overflow: hidden; position: relative; background: #030712; color: #f3f4f6; font-family: system-ui, sans-serif }
    main { position: absolute; left: 80px; top: 185px; width: 580px }
    h1 { font-size: 120px; line-height: 1; letter-spacing: -4px; color: #818cf8 }
    p { margin-top: 28px; font-size: 40px; line-height: 1.3; text-wrap: balance }
    small { display: block; margin-top: 32px; font-size: 28px; color: #9ca3af }
    i { position: absolute; width: 230px; height: 330px; border-radius: 18px; border: 6px solid #030712; padding: 22px; display: flex; flex-direction: column; justify-content: flex-end; gap: 12px }
    i b { height: 14px; width: 80%; border-radius: 7px; background: #ffffff66 }
    i u { height: 14px; width: 50%; border-radius: 7px; background: #ffffff33 }
</style>${cards}<main><h1>AniTrack</h1><p>Discover, track and manage your anime</p><small>anitrack.app</small></main>`

const browser = await chromium.launch({ executablePath: process.env.PW_EXE })
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } })
await page.setContent(html)
await page.screenshot({ path: out })
await browser.close()
