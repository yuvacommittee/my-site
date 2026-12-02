'use strict';
const fetch = require('node-fetch');

function reply(statusCode, payload) {
  return {
    statusCode,
    headers: {
      'Content-Type': 'application/json; charset=utf-8',
      'Cache-Control': 'no-store, private',
      'Vary': 'Cookie'
    },
    body: JSON.stringify(payload)
  };
}

async function readJson(response, label) {
  const raw = await response.text();
  try {
    return JSON.parse(raw);
  } catch (_) {
    throw new Error(`${label} ने JSON के बजाय HTML/अमान्य response दिया (HTTP ${response.status})।`);
  }
}

exports.handler = async (event) => {
  const api = (process.env.BACKEND_API_URL || '').trim();
  const secret = (process.env.NETLIFY_PROXY_SECRET || '').trim();
  const scriptUrl = (process.env.SCRIPT_URL || '').trim();
  const sheetToken = (process.env.SECRET_TOKEN || '').trim();

  if (!api || !secret || !scriptUrl || !sheetToken) {
    return reply(500, { status: 'error', message: 'Netlify Environment Variables अधूरे हैं।' });
  }

  let apiUrl;
  try {
    apiUrl = new URL(api);
    if (apiUrl.protocol !== 'https:' || apiUrl.hostname !== 'datasathi.byethost24.com' ||
        apiUrl.pathname !== '/admin/netlify-api.php') {
      return reply(500, { status: 'error', message: 'BACKEND_API_URL को https://datasathi.byethost24.com/admin/netlify-api.php पर सेट करें।' });
    }
  } catch (_) {
    return reply(500, { status: 'error', message: 'BACKEND_API_URL मान्य URL नहीं है।' });
  }

  const cookie = (event.headers && (event.headers.cookie || event.headers.Cookie)) || '';
  if (!cookie) return reply(401, { status: 'error', message: 'कृपया पहले Login करें।' });

  try {
    const authUrl = new URL(apiUrl);
    authUrl.searchParams.set('action', 'me');
    const authResponse = await fetch(authUrl.toString(), {
      headers: { 'Accept': 'application/json', 'Cookie': cookie, 'X-Myli-Proxy-Key': secret },
      timeout: 20000
    });
    const session = await readJson(authResponse, 'Authentication API');
    if (!authResponse.ok || !session.authenticated || !session.shop) {
      return reply(401, { status: 'error', message: session.message || 'Login session समाप्त है। कृपया दोबारा Login करें।' });
    }
    if (Number(session.shop.must_change_password) === 1) {
      return reply(403, { status: 'error', message: 'पहले अपना Password बदलें।' });
    }

    const contextUrl = new URL(apiUrl);
    contextUrl.searchParams.set('action', 'shop-sheet-context');
    const contextResponse = await fetch(contextUrl.toString(), {
      headers: { 'Accept': 'application/json', 'Cookie': cookie, 'X-Myli-Proxy-Key': secret },
      timeout: 20000
    });
    const context = await readJson(contextResponse, 'Shop context API');
    if (!contextResponse.ok || !context.sheet_id) {
      return reply(400, { status: 'error', message: context.message || 'इस दुकान की Sheet ID उपलब्ध नहीं है।' });
    }

    const dataUrl = new URL(scriptUrl);
    dataUrl.searchParams.set('shop', context.sheet_id);
    dataUrl.searchParams.set('token', sheetToken);
    dataUrl.searchParams.set('format', 'json');

    const dataResponse = await fetch(dataUrl.toString(), { timeout: 30000 });
    const data = await readJson(dataResponse, 'Google Sheet API');
    return reply(dataResponse.status, data);
  } catch (error) {
    return reply(502, { status: 'error', message: error.message || 'डेटा सर्वर से संपर्क नहीं हो पाया।' });
  }
};
