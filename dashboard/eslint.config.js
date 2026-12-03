import js from '@eslint/js'
import { defineConfig } from 'eslint/config'
import prettier from 'eslint-config-prettier/flat'
import vue from 'eslint-plugin-vue'
import globals from 'globals'
import ts from 'typescript-eslint'

export default defineConfig([
  { ignores: ['node_modules/**', 'dist/**', 'coverage/**'] },
  {
    files: ['src/**/*.{ts,vue}'],
    extends: [js.configs.recommended, ts.configs.recommended, vue.configs['flat/essential']],
    languageOptions: {
      globals: globals.browser,
      parserOptions: { parser: ts.parser },
    },
    rules: {
      '@typescript-eslint/no-unused-vars': [
        'error',
        { argsIgnorePattern: '^_', ignoreRestSiblings: true },
      ],
      'no-undef': 'off',
    },
  },
  {
    files: ['*.{js,ts}', 'tests/**/*.mjs'],
    extends: [js.configs.recommended, ts.configs.recommended],
    languageOptions: { globals: globals.node },
  },
  prettier,
])
