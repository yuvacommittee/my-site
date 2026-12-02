const fetch = require('node-fetch');

exports.handler = async (event) => {
  const api = process.env.BACKEND_API_URL;
  const secret = process.env.NETLIFY_PROXY_SECRET;
  const scriptUrl = process.env.SCRIPT_URL;
  const sheetToken = process.env.SECRET_TOKEN;
  if (!api || !secret || !scriptUrl || !sheetToken) return {statusCode:500,headers:{'Content-Type':'application/json'},body:JSON.stringify({status:'error',message:'Server configuration missing'})};
  const cookie = (event.headers && event.headers.cookie) || '';
  if (!cookie) return {statusCode:401,headers:{'Content-Type':'application/json'},body:JSON.stringify({status:'error',message:'कृपया Login करें।'})};
  try {
    const auth = await fetch(`${api}${api.includes('?')?'&':'?'}action=me`, {headers:{'Accept':'application/json','Cookie':cookie,'X-Myli-Proxy-Key':secret}});
    const session = await auth.json();
    if (!auth.ok || !session.authenticated || !session.shop) return {statusCode:401,headers:{'Content-Type':'application/json'},body:JSON.stringify({status:'error',message:'Login session समाप्त है।'})};
    if (session.shop.must_change_password) return {statusCode:403,headers:{'Content-Type':'application/json'},body:JSON.stringify({status:'error',message:'पहले अपना Password बदलें।'})};
    // Sheet ID is looked up only on the private backend; it is never accepted from the browser.
    const ctx = await fetch(`${api}${api.includes('?')?'&':'?'}action=shop-sheet-context`, {headers:{'Accept':'application/json','Cookie':cookie,'X-Myli-Proxy-Key':secret}});
    const c = await ctx.json();
    if (!ctx.ok || !c.sheet_id) return {statusCode:400,headers:{'Content-Type':'application/json'},body:JSON.stringify({status:'error',message:'इस दुकान की Sheet ID उपलब्ध नहीं है।'})};
    const url = `${scriptUrl}?shop=${encodeURIComponent(c.sheet_id)}&token=${encodeURIComponent(sheetToken)}&format=json`;
    const response = await fetch(url);
    const data = await response.json();
    return {statusCode:response.status,headers:{'Content-Type':'application/json','Cache-Control':'no-store'},body:JSON.stringify(data)};
  } catch (e) {
    return {statusCode:502,headers:{'Content-Type':'application/json'},body:JSON.stringify({status:'error',message:'डेटा सर्वर से संपर्क नहीं हो पाया।'})};
  }
};
