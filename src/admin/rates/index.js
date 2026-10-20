import { createRoot } from '@wordpress/element';
import App from './App';
import './index.scss';

const root = document.getElementById('mbc-rates-app');
if (root && window.mbcRates) {
  createRoot(root).render(<App boot={window.mbcRates} />);
}
