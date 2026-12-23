// Pictures for README and directory, from the Joomla 6 test site
import { createRequire } from 'module'; const { chromium } = createRequire(process.env.PW || process.cwd() + '/')('playwright');
const a = 'http://localhost:8096/administrator/index.php', b = await chromium.launch(), p = await b.newPage({ viewport: { width: 1400, height: 760 } });
await p.goto(a); await p.fill('[name=username]', 'dev'); await p.fill('[name=passwd]', 'dev-password-12'); await p.click('#btn-login-submit'); await p.waitForSelector('#sidebarmenu, .sidebar-wrapper'); await p.waitForTimeout(1500);
const open = async q => { await p.goto(`${a}?option=com_patternredirects${q}`); await p.waitForTimeout(700); };
const go = async s => { await Promise.all([p.waitForNavigation(), p.click(s)]); await p.waitForTimeout(700); };
await open('&view=import'); await p.check('#from_csv'); await p.fill('#import_text', '/wiki/*,/docs/$1\n/shop/*,https://shop.example.com/$1\n/kontakt.html,/contact\n/summer-sale,/offers,302\n/old-forum/*,,410\n/broken,javascript:x'); await go('button[value="import.preview"]'); await p.setViewportSize({ width: 1400, height: 1130 }); await p.waitForTimeout(400); await p.screenshot({ path: 'docs/import.png' });
await p.check('#import_enable'); await go('button[value="import.run"]'); await p.setViewportSize({ width: 1400, height: 880 });
await open(''); await p.fill('#test_address', '/wiki/setup/first-steps?lang=en'); await go('form:has(#test_address) button'); await p.screenshot({ path: 'docs/rules.png' }); await b.close();
