'use strict';
const fetch = require('node-fetch');

function json(statusCode, payload) {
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

exports.handler = async (event) => {
  const base = (process.env.BACKEND_API_URL || '').trim();
  const secret = (process.env.NETLIFY_PROXY_SECRET || '').trim();

  if (!base || !secret) {
    return json(500, { ok: false, message: 'Netlify में BACKEND_API_URL या NETLIFY_PROXY_SECRET सेट नहीं है।' });
  }

  // Only allow the intended PHP API endpoint; never accept a browser-supplied target URL.
  let targetUrl;
  try {
    targetUrl = new URL(base);
    if (targetUrl.protocol !== 'https:' || targetUrl.hostname !== 'datasathi.byethost24.com' ||
        targetUrl.pathname !== '/admin/netlify-api.php') {
      return json(500, { ok: false, message: 'BACKEND_API_URL का endpoint सही नहीं है। इसे /admin/netlify-api.php पर सेट करें।' });
    }
  } catch (_) {
    return json(500, { ok: false, message: 'BACKEND_API_URL मान्य URL नहीं है।' });
  }

  const params = new URLSearchParams(event.queryStringParameters || {});
  const query = params.toString();
  if (query) targetUrl.search = query;

  const incomingHeaders = event.headers || {};
  const cookie = incomingHeaders.cookie || incomingHeaders.Cookie || '';
  const csrf = incomingHeaders['x-csrf-token'] || incomingHeaders['X-CSRF-Token'] || '';

  const headers = {
    'Accept': 'application/json',
    'X-Myli-Proxy-Key': secret
  };
  if (cookie) headers.Cookie = cookie;
  if (csrf) headers['X-CSRF-Token'] = csrf;
  if (event.httpMethod !== 'GET' && event.httpMethod !== 'HEAD') {
    headers['Content-Type'] = 'application/json';
  }

  try {
    const response = await fetch(targetUrl.toString(), {
      method: event.httpMethod,
      headers,
      body: ['GET', 'HEAD'].includes(event.httpMethod) ? undefined : (event.body || '{}'),
      redirect: 'manual',
      timeout: 25000
    });

    const body = await response.text();
    const contentType = response.headers.get('content-type') || '';
    const finalUrl = response.url || targetUrl.toString();
    const location = response.headers.get('location') || '';
    const server = response.headers.get('server') || '';
    const isJson = contentType.toLowerCase().includes('application/json');

    // Temporary diagnostics: never log secrets, cookies, request bodies, or full HTML.
    if (!isJson) {
      const titleMatch = body.match(/<title[^>]*>([\\s\\S]*?)<\\/title>/i);
      const title = titleMatch
        ? titleMatch[1].replace(/<[^>]*>/g, '').replace(/\\s+/g, ' ').trim().slice(0, 120)
        : '(no HTML title found)';
      const htmlStart = body
        .replace(/<script[\\s\\S]*?<\\/script>/gi, '[script removed]')
        .replace(/<style[\\s\\S]*?<\\/style>/gi, '[style removed]')
        .replace(/<[^>]*>/g, ' ')
        .replace(/\\s+/g, ' ')
        .trim()
        .slice(0, 180);

      console.error('[MYLI_BACKEND_DIAG]', JSON.stringify({
        upstreamStatus: response.status,
        contentType,
        finalUrl,
        location,
        server,
        bodyLength: body.length,
        title,
        htmlTextPreview: htmlStart
      }));
      return json(502, {
        ok: false,
        message: `Private PHP API ने JSON के बजाय HTML/अमान्य response दिया (HTTP ${response.status})। Netlify Function Logs में [MYLI_BACKEND_DIAG] देखें।`
      });
    }

    const result = {
      statusCode: response.status,
      headers: {
        'Content-Type': 'application/json; charset=utf-8',
        'Cache-Control': 'no-store, private',
        'Vary': 'Cookie'
      },
      body
    };

    // Rewrite the PHP session cookie for the Netlify origin.
    const rawCookies = response.headers.raw()['set-cookie'] || [];
    if (rawCookies.length) {
      const cookies = rawCookies.map((cookieValue) => {
        let c = cookieValue
          .replace(/;\\s*Domain=[^;]+/ig, '')
          .replace(/;\\s*Path=[^;]+/ig, '; Path=/')
          .replace(/;\\s*SameSite=[^;]+/ig, '; SameSite=Lax');
        if (!/;\\s*Path=/i.test(c)) c += '; Path=/';
        if (!/;\\s*Secure/i.test(c)) c += '; Secure';
        if (!/;\\s*HttpOnly/i.test(c)) c += '; HttpOnly';
        return c;
      });
      result.multiValueHeaders = { 'Set-Cookie': cookies };
    }
    return result;
  } catch (error) {
    return json(502, { ok: false, message: 'Private ByetHost backend से संपर्क नहीं हो पाया। Netlify Function logs जाँचें।' });
  }
};
