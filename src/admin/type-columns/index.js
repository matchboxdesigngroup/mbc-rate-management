import { createRoot } from '@wordpress/element';
import App from './App';
import './index.scss';

const root = document.getElementById('mbc-type-columns-app');
if (root && window.mbcTypeColumns) {
  createRoot(root).render(<App boot={window.mbcTypeColumns} />);
}
