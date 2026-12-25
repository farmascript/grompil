const allowedOrigins = new Set([
  'https://grompil.com',
  'https://www.grompil.com',
  'https://test.grompil.com'
]);

if (allowedOrigins.has(location.origin)) {
  window.addEventListener('message', (event) => {
    if (event.source !== window || event.origin !== location.origin || event.data?.__grompilEid !== true || event.data.type !== 'WATCH') return;
    chrome.runtime.sendMessage({ type: 'GROMPIL_EID_WATCH', active: Boolean(event.data.active) })
      .then((result) => {
        window.postMessage({ __grompilEid: true, type: 'WATCH_ACK', ok: Boolean(result?.ok), error: result?.error || '' }, location.origin);
      })
      .catch(() => {
        window.postMessage({ __grompilEid: true, type: 'BRIDGE_ERROR', code: 'native_host_unavailable' }, location.origin);
      });
  });
  chrome.runtime.onMessage.addListener((message) => {
    if (message?.type === 'CARD_XML') {
      window.postMessage({ __grompilEid: true, type: 'CARD_XML', xml: message.xml }, location.origin);
    } else if (message?.type === 'CARD_DATA') {
      window.postMessage({ __grompilEid: true, type: 'CARD_DATA', data: message.data }, location.origin);
    } else if (message?.type === 'BRIDGE_ERROR') {
      window.postMessage({ __grompilEid: true, type: 'BRIDGE_ERROR', code: message.code }, location.origin);
    }
  });
}
