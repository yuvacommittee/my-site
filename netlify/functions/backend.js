const fetch = require('node-fetch');

exports.handler = async (event) => {
  const base = process.env.BACKEND_API_URL;
  const secret = process.env.NETLIFY_PROXY_SECRET;
  if (!base || !secret) return { statusCode: 500, headers: {'Content-Type':'application/json'}, body: JSON.stringify({ok:false,message:'Netlify environment variables are missing.'}) };
  const query = event.rawQuery || new URLSearchParams(event.queryStringParameters || {}).toString();
  const target = `${base}${base.includes('?') ? '&' : '?'}${query}`;
  const headers = {'Accept':'application/json','X-Myli-Proxy-Key':secret};
  if (event.headers && event.headers.cookie) headers.Cookie = event.headers.cookie;
  if (event.headers && event.headers['x-csrf-token']) headers['X-CSRF-Token'] = event.headers['x-csrf-token'];
  if (event.httpMethod !== 'GET' && event.httpMethod !== 'HEAD') headers['Content-Type'] = 'application/json';
  try {
    const response = await fetch(target, {method:event.httpMethod, headers, body:['GET','HEAD'].includes(event.httpMethod) ? undefined : (event.body || '{}'), redirect:'manual'});
    const body = await response.text();
    const outHeaders = {'Content-Type':response.headers.get('content-type') || 'application/json','Cache-Control':'no-store'};
    const rawCookies = response.headers.raw()['set-cookie'] || [];
    const cookies = rawCookies.map(c => c.replace(/;\s*Domain=[^;]+/ig,'').replace(/;\s*Path=[^;]+/ig,'; Path=/').replace(/;\s*SameSite=[^;]+/ig,'; SameSite=Lax') + (/;\s*Secure/i.test(c) ? '' : '; Secure'));
    const result = {statusCode:response.status,headers:outHeaders,body};
    if (cookies.length) result.multiValueHeaders = {'Set-Cookie':cookies};
    return result;
  } catch (e) {
    return {statusCode:502,headers:{'Content-Type':'application/json','Cache-Control':'no-store'},body:JSON.stringify({ok:false,message:'Private backend से संपर्क नहीं हो पाया।'})};
  }
};
