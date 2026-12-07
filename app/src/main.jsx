import React from 'react';
import ReactDOM from 'react-dom/client';
import App from './App.jsx';
import './lib/i18n';
import { initErrorReporter } from './lib/errorReporter';
import './index.css';
import 'katex/dist/katex.min.css';

// Off unless VITE_GLITCHTIP_DSN is set at build time.
initErrorReporter(import.meta.env.VITE_GLITCHTIP_DSN);

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>,
);
