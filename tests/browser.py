"""Local smoke test: python tests/browser.py (PHP server on 8765, Chromium installed)."""
from pathlib import Path
import base64, re, os
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
url='http://127.0.0.1:8765/'
offline=os.getenv('OFFLINE')=='1'
html=(root/'index.html').read_text()
if offline:
 html=html.replace('<link rel="stylesheet" href="assets/css/style.css">','<style>'+(root/'assets/css/style.css').read_text()+'</style>').replace('<script defer src="assets/js/main.js"></script>','')
 html=html.replace('</body>','<script>'+(root/'assets/js/main.js').read_text()+'</script></body>')
 def inline(m):
  path=root/m.group(1);return 'src="data:image/svg+xml;base64,'+base64.b64encode(path.read_bytes()).decode()+'"'
 html=re.sub(r'src="(assets/[^" ]+\.svg)"',inline,html)
with sync_playwright() as p:
 browser=p.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox'])
 for w in [320,375,390,768,1024,1440,1920]:
  page=browser.new_page(viewport={'width':w,'height':900 if w>=768 else 844},reduced_motion='reduce')
  errors=[];page.on('pageerror',lambda e: errors.append(str(e)))
  bad=[];page.on('response',lambda r:bad.append((r.status,r.url)) if r.status>=400 else None)
  page.set_content(html) if offline else page.goto(url);page.wait_for_load_state('networkidle');page.evaluate('document.querySelectorAll("img[loading=lazy]").forEach(i=>i.loading="eager")');page.wait_for_load_state('networkidle')
  assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'),f'overflow {w}'
  assert page.evaluate('[...document.images].every(i=>i.complete&&i.naturalWidth>0)')
  if w in [390,1440]:
   page.screenshot(path=str(root/f'screenshots/{w}-hero.png'))
   page.screenshot(path=str(root/f'screenshots/{w}-full.png'),full_page=True)
  if w<1100:
   page.locator('.menu-toggle').click();assert page.locator('#nav').is_visible();page.locator('#nav a[href="#courses"]').click();assert not page.locator('#nav').is_visible()
  else: page.locator('#nav a[href="#courses"]').click()
  page.wait_for_timeout(100);assert page.locator('#nav a[href="#courses"]').get_attribute('aria-current')=='location'
  page.locator('[data-course="Китайский"]').click();assert page.locator('#course-dialog').is_visible();page.keyboard.press('Escape');assert not page.locator('#course-dialog').is_visible()
  page.locator('[data-course="Немецкий"]').click();page.locator('#choose-course').click();assert page.locator('[name=language]').input_value()=='Немецкий'
  page.locator('[data-gallery="0"]').click();assert page.locator('#lightbox').is_visible();page.locator('#gallery-next').click();assert '2 / 3' in page.locator('#gallery-caption').inner_text();page.keyboard.press('ArrowLeft');assert '1 / 3' in page.locator('#gallery-caption').inner_text();page.keyboard.press('Escape');assert not page.locator('#lightbox').is_visible()
  page.locator('summary').nth(0).click();assert page.locator('details').nth(0).get_attribute('open') is not None;page.locator('summary').nth(1).click();page.wait_for_timeout(100);assert page.locator('details').nth(0).get_attribute('open') is None
  page.locator('[name=name]').fill('Тест');page.locator('[name=phone]').fill('123');page.locator('[name=audience]').select_option('Взрослый');page.locator('[name=format]').select_option('Групповой');page.locator('[name=consent]').check();page.locator('.submit').click();assert not page.locator('[name=phone]').evaluate('(e)=>e.validity.valid');page.locator('[name=phone]').fill('+70000000000');page.locator('.submit').click();page.locator('.form-status.error').wait_for();assert 'недоступна' in page.locator('.form-status').inner_text()
  assert not errors,errors;assert all(s==503 and u.endswith('/api/send.php') for s,u in bad),bad
  print(f'PASS {w}: layout, images, navigation, modal, selection, lightbox, FAQ, form validation/offline-or-503, JS errors=0',flush=True);page.close()
 browser.close()
