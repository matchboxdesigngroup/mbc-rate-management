import { createRoot } from '@wordpress/element';
import App from './App';
import './index.scss';

const root = document.getElementById('mbc-rate-details-app');
if (root && window.mbcProductEdit) {
  createRoot(root).render(<App boot={window.mbcProductEdit} />);
}
