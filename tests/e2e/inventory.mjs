import assert from 'node:assert/strict'
import { chromium } from '../../frontend/node_modules/playwright/index.mjs'

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  await page.goto('http://127.0.0.1:5173/movimientos')
  await page.waitForURL('**/login')
  await page.locator('#login-name').fill('admin-prueba@madu.example')
  await page.locator('#login-password').fill('madu-local-2026')
  await page.getByRole('button', { name: 'Iniciar sesión' }).click()
  await page.waitForURL(url => !url.pathname.endsWith('/login'))
  await page.goto('http://127.0.0.1:5173/movimientos')
  const form = page.locator('form.movement-form')
  await form.getByRole('button', { name: 'Registrar movimiento' }).waitFor()
  assert.match(await form.getByLabel('Producto', { exact: true }).innerText(), /<img src=x onerror=window.maduXss=1>/)
  assert.equal(await form.locator('img[src=x]').count(), 0)
  await form.getByLabel('Cantidad', { exact: false }).fill('2')
  await form.getByLabel('Referencia (opcional)').fill('<img src=x onerror=window.maduXss=1>')
  const entry = page.waitForResponse(r => r.url().endsWith('/api/movimientos') && r.request().method() === 'POST')
  await form.getByRole('button', { name: 'Registrar movimiento' }).click()
  const response = await entry
  assert.equal(response.status(), 201)
  assert.equal((await response.json()).data.saldo_posterior, '24.00')
  await page.reload()
  await page.locator('.stock-callout strong').waitFor()
  assert.match(await page.locator('.stock-callout strong').innerText(), /24[.,]00/)
  assert.equal(await page.evaluate(() => window.maduXss), undefined)
  await form.getByLabel('Tipo de movimiento').selectOption('salida')
  await form.getByLabel('Cantidad', { exact: false }).fill('1')
  const exit = page.waitForResponse(r => r.url().endsWith('/api/movimientos') && r.request().method() === 'POST')
  await form.getByRole('button', { name: 'Registrar movimiento' }).click()
  const output = await exit
  assert.equal(output.status(), 201)
  assert.equal((await output.json()).data.saldo_posterior, '12.00')
  const unauth = await page.request.post('http://127.0.0.1:5173/api/movimientos', { data: {} })
  assert.equal(unauth.status(), 401)
  await page.screenshot({ path: 'e2e-inventory.png', fullPage: true })
  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await page.waitForURL('**/login')
  console.log('E2E: acceso, protección de ruta, entrada, persistencia, salida y logout aprobados')
} finally {
  await browser.close()
}
