import { startPublicMarketing } from './marketing-preferences.js';
import { mountThemeDocument } from './theme-runtime.js';
import { refreshPublicDocument, startDevelopmentRefresh, startPreviewBridge } from './preview-bridge.js';

const isPreview = document.body.hasAttribute('data-preview-managed-body');
const refresh = isPreview ? startPreviewBridge() : refreshPublicDocument;

if (!isPreview) startPublicMarketing();

if (!document.body.hasAttribute('data-marketing-redirect')) void mountThemeDocument();
startDevelopmentRefresh(refresh);
