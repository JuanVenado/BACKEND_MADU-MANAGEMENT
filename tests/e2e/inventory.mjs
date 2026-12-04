import assert from 'node:assert/strict'
import { chromium } from '../../frontend/node_modules/playwright/index.mjs'

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()
try {
  await page.goto('http://127.0.0.1:5173/movimientos')
  await page.waitForURL('**/login')
  await page.locator('#login-name').fill('admin-prueba@madu.example')
  await page.locator('#login-password').fill('madu-local-2026')
  await page.getByRole('button', { name: 'Iniciar sesión' }).click()
  await page.waitForURL(url => !url.pathname.endsWith('/login'))
  await page.goto('http://127.0.0.1:5173/movimientos')
  const form = page.locator('form.movement-form')
  await form.getByRole('button', { name: 'Registrar movimiento' }).waitFor()
  const field = name => form.locator('label.form-field').filter({
    has: page.locator('span').filter({ hasText: name }),
  })
  const product = field(/^Producto$/).locator('select')
  const option = product.locator('option').filter({ hasText: 'MADU-SEED-001' })
  await option.waitFor({ state: 'attached' })
  assert.match(await option.textContent(), /<img src=x onerror=window.maduXss=1>/)
  await product.selectOption(await option.getAttribute('value'))
  assert.equal(await form.locator('img[src=x]').count(), 0)
  await form.locator('input[type=number]').fill('2')
  await field(/^Referencia \(opcional\)$/).locator('input').fill('<img src=x onerror=window.maduXss=1>')
  const entry = page.waitForResponse(r => r.url().endsWith('/api/movimientos') && r.request().method() === 'POST')
  await form.getByRole('button', { name: 'Registrar movimiento' }).click()
  const response = await entry
  assert.equal(response.status(), 201)
  assert.equal((await response.json()).data.saldo_posterior, '24.00')
  await page.reload()
  await page.locator('.stock-callout strong').waitFor()
  assert.match(await page.locator('.stock-callout strong').innerText(), /24[.,]00/)
  assert.equal(await page.evaluate(() => window.maduXss), undefined)
  await field(/^Tipo de movimiento$/).locator('select').selectOption('salida')
  await form.locator('input[type=number]').fill('1')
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
} catch (error) {
  await page.screenshot({ path: 'e2e-inventory.png', fullPage: true }).catch(() => {})
  console.error('E2E failed at', page.url())
  throw error
} finally {
  await browser.close()
}
