// @ts-check
import { defineConfig } from 'astro/config'

import tailwindcss from '@tailwindcss/vite'

import sitemap from '@astrojs/sitemap'

// https://astro.build/config
export default defineConfig({
	vite: {
		plugins: [tailwindcss()],
		server: {
			proxy: {
				'/api': 'http://localhost:8000'
			}
		}
	},
	site: 'https://newsletter.lemarket.co',
	trailingSlash: 'always',
	build: {
		format: 'file'
	},
	integrations: [
		sitemap({
			filter: (page) => !page.includes('/gracias')
		})
	]
})
