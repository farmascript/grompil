const HOST_NAME = 'com.grompil.eid_bridge';
let port = null;
let activeTabs = new Set();
let activeTabId = null;
let connecting = false;

function sendToTabs(message) {
  if (!Number.isInteger(activeTabId) || !activeTabs.has(activeTabId)) return;
  chrome.tabs.sendMessage(activeTabId, message).catch(() => activeTabs.delete(activeTabId));
}

function attachHost() {
  if (port || connecting) return;
  connecting = true;
  try {
    port = chrome.runtime.connectNative(HOST_NAME);
    port.onMessage.addListener((message) => {
      if (message?.type === 'CARD_XML') sendToTabs({ type: 'CARD_XML', xml: message.xml });
      if (message?.type === 'CARD_DATA') sendToTabs({ type: 'CARD_DATA', data: message.data });
      if (message?.type === 'ERROR') sendToTabs({ type: 'BRIDGE_ERROR', code: message.code || 'read_failed' });
    });
    port.onDisconnect.addListener(() => {
      const error = chrome.runtime.lastError?.message || 'native_host_disconnected';
      port = null;
      connecting = false;
      if (activeTabs.size) sendToTabs({ type: 'BRIDGE_ERROR', code: error });
    });
    connecting = false;
  } catch (error) {
    connecting = false;
    sendToTabs({ type: 'BRIDGE_ERROR', code: String(error?.message || 'native_host_unavailable') });
  }
}

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
  const tabId = sender.tab?.id;
  let senderOrigin = '';
  try { senderOrigin = new URL(sender.url || '').origin; } catch { senderOrigin = ''; }
  if (!Number.isInteger(tabId) || !['https://grompil.com', 'https://www.grompil.com', 'https://test.grompil.com'].includes(senderOrigin)) {
    sendResponse({ error: 'origin_not_allowed' });
    return false;
  }
  if (message?.type !== 'GROMPIL_EID_WATCH') return false;
  if (message.active) {
    activeTabs.add(tabId);
    activeTabId = tabId;
    attachHost();
    if (port) port.postMessage({ type: 'WATCH', active: true });
  } else {
    activeTabs.delete(tabId);
    if (activeTabId === tabId) activeTabId = Array.from(activeTabs).pop() || null;
    if (port) port.postMessage({ type: 'WATCH', active: activeTabs.size > 0 });
  }
  sendResponse({ ok: true });
  return false;
});

chrome.tabs.onRemoved.addListener((tabId) => {
  activeTabs.delete(tabId);
  if (activeTabId === tabId) activeTabId = Array.from(activeTabs).pop() || null;
  if (port) port.postMessage({ type: 'WATCH', active: activeTabs.size > 0 });
});

chrome.tabs.onActivated.addListener(({ tabId }) => {
  activeTabId = tabId;
});
