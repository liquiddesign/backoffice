import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

// Jeden soubor dist/app.js (ES modul) bez dalších chunků — vydává ho AssetPresenter z vendoru.
// Vzhled je v dist/backoffice.css (sdílený s Latte stránkami), komponenty vlastní CSS nemají.
export default defineConfig({
	plugins: [vue()],
	define: {
		__VUE_OPTIONS_API__: false,
		__VUE_PROD_DEVTOOLS__: false,
		__VUE_PROD_HYDRATION_MISMATCH_DETAILS__: false,
	},
	build: {
		outDir: '../dist',
		emptyOutDir: false,
		target: 'es2020',
		cssCodeSplit: false,
		rollupOptions: {
			input: 'src/main.js',
			output: {
				entryFileNames: 'app.js',
				inlineDynamicImports: true,
				assetFileNames: 'app.[ext]',
			},
		},
	},
});
