// @vitest-environment happy-dom
import { createApp } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it } from 'vitest'
import Breadcrumbs from './Breadcrumbs.vue'

describe('breadcrumbs', () => {
  it('renders linked parent pages and marks the current page', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/', component: { template: '<div />' } },
        { path: '/catalog', component: { template: '<div />' } },
      ],
    })
    await router.push('/catalog')
    await router.isReady()
    const container = document.createElement('div')
    document.body.appendChild(container)
    const app = createApp(Breadcrumbs, {
      items: [{ label: 'Кабинет', to: '/' }, { label: 'Каталог' }],
    }).use(router)
    app.mount(container)

    expect(container.querySelector('nav[aria-label="Хлебные крошки"]')).not.toBeNull()
    expect(container.querySelector<HTMLAnchorElement>('a')?.getAttribute('href')).toBe('/')
    expect(container.querySelector('[aria-current="page"]')?.textContent).toBe('Каталог')

    app.unmount()
    container.remove()
  })
})
