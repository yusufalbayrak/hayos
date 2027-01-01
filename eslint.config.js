// React kaynakları için güvenlik ve CSP korumaları.
import tsParser from '@typescript-eslint/parser';

export default [
  {
    files: ['src/**/*.{ts,tsx}'],
    languageOptions: {
      parser: tsParser,
      ecmaVersion: 2020,
      sourceType: 'module',
    },
    rules: {
      'no-eval': 'error',
      'no-implied-eval': 'error',
      'no-new-func': 'error',
      'no-restricted-syntax': [
        'error',
        {
          selector: 'AssignmentExpression[left.property.name="innerHTML"], JSXAttribute[name.name="dangerouslySetInnerHTML"]',
          message: 'HTML doğrudan DOM’a basılamaz.',
        },
        {
          selector: 'JSXAttribute[name.name="style"]',
          message: 'Inline style yasak: tasarım tokenı veya CSS sınıfı kullanın.',
        },
        {
          selector: 'CallExpression[callee.object.name="document"][callee.property.name="write"]',
          message: 'document.write yasak.',
        },
        {
          selector: 'CallExpression[callee.name="alert"],CallExpression[callee.name="prompt"],CallExpression[callee.name="confirm"],CallExpression[callee.object.name="window"][callee.property.name=/^(alert|prompt|confirm)$/]',
          message: 'Native alert/prompt/confirm yasak: dialog bileşeni kullanın.',
        },
      ],
    },
  },
];
