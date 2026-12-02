MYLI DATAHUB — NETLIFY SHOP FRONTEND
======================================

यह deploy package ग्राहक के लिए Netlify frontend बनाता है।
ग्राहक का URL: https://myli.netlify.app/shop/

ByetHost का shop-dashboard.php ग्राहक के browser में नहीं खुलेगा।
ByetHost PHP/MySQL private backend रहेगा; Netlify Functions server-to-server API call करेंगी।

DEPLOY STRUCTURE
----------------
netlify.toml
shop/index.html
netlify/functions/backend.js
netlify/functions/getShopData.js
netlify/functions/package.json
package.json
package-lock.json

NETLIFY ENVIRONMENT VARIABLES
-----------------------------
BACKEND_API_URL
  https://datasathi.byethost24.com/admin/netlify-api.php

NETLIFY_PROXY_SECRET
  वही secret जो ByetHost /admin/config/config.php में NETLIFY_PROXY_SECRET के रूप में set है।
  इस value को chat, public ZIP, GitHub या browser code में न डालें।

SCRIPT_URL
  आपका existing Google Apps Script Web App / data API URL (वही जो पुराने working Netlify function में था)।

SECRET_TOKEN
  Google Apps Script का existing SECRET_TOKEN (वही पुराना working token)।

महत्वपूर्ण:
- सभी चार variables Netlify Site configuration > Environment variables में रखें।
- Variables बदलने के बाद Netlify redeploy करें।
- BACKEND_API_URL को shop-dashboard.php या shop-login.php पर न रखें।
  यह netlify-api.php होना जरूरी है।
- ByetHost पर admin/netlify-api.php और config/config.php मौजूद रहने चाहिए।
- PHP API को browser से सीधे नहीं खोलना है; proxy secret के बिना उसे 403 देना चाहिए।
- Netlify Functions root URL पर रहेंगी: /.netlify/functions/backend और /.netlify/functions/getShopData
- ग्राहक URL /shop/ रहेगा।

SECURITY ACTION REQUIRED
------------------------
आपके दिए हुए admin ZIP में config.php के अंदर database password, NETLIFY_PROXY_SECRET और
MASTER_SYNC_API_KEY plain text में मौजूद थे। इन्हें exposed मानें और rotate करें:
1. ByetHost MySQL/vPanel password बदलें और live config.php में नया password रखें।
2. नया random NETLIFY_PROXY_SECRET बनाकर config.php और Netlify Environment Variables दोनों में समान रखें।
3. MASTER_SYNC_API_KEY भी rotate करें और Google Apps Script Script Properties में नई value रखें।
Secrets को इस deploy ZIP में शामिल न करें।

TEST ORDER
----------
1. https://myli.netlify.app/shop/ खोलें — login screen दिखनी चाहिए।
2. FPS ID/password से login करें।
3. पहली login पर password change screen दिखनी चाहिए (यदि account पर must_change_password=1 है)।
4. Dashboard पर shop name/address और Google Sheet rows दिखनी चाहिए।
5. Refresh, Excel, PDF, Print और Logout जाँचें।

यदि कोई error आए तो Netlify Functions logs में backend/getShopData function का status देखें।
