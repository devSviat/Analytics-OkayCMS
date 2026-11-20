{if $sviat_analytics_live}
<script>
{if $settings->sviat__analytics__gtm_id}
var ga4_analytics = true;
{* user_id читає контейнер GTM змінною типу «Змінна JavaScript» з такою самою
   назвою. У коді сайту читача немає - прибирати його однаково не можна. *}
{if !empty($user)}var user_id = '{$user->id|escape:'javascript'}';{/if}
{if !$settings->sviat__analytics__gtm_first_party}
<!-- Google Tag Manager -->
{* База контейнера окремим параметром: із заповненим шляхом Google tag gateway
   він їде з нашого домену, і той самий контейнер уже знає, що хіти слати теж
   туди. Адресу не можна складати конкатенацією тут - переписати її потім нікому. *}
{literal}(function(w,d,s,l,i,g){w[l]=w[l]||[];w[l].push({'gtm.start':
        new Date().getTime(),event:'gtm.js'});const f=d.getElementsByTagName(s)[0],
    j=d.createElement(s),dl=l!=='dataLayer'?'&l='+l:'';j.async=true;j.src=
    g+'/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','{/literal}{$settings->sviat__analytics__gtm_id|escape:'javascript'}','{if $settings->sviat__analytics__gtm_gateway_path}{$settings->sviat__analytics__gtm_gateway_path|escape:'javascript'}{else}https://www.googletagmanager.com{/if}');
{else}
{* Свій завантажувач тут дав би другу копію того самого контейнера.
   dataLayer оголошуємо самі: analytics.js пушить у нього до старту контейнера. *}
window.dataLayer = window.dataLayer || [];
{/if}
{else}var ga4_analytics = false;
{/if}
var route_name = '{$route_name|escape:'javascript'}';
var controller = '{$controller|escape:'javascript'}';
{if $order && $route_name === 'order'}
var order_url = '{$order->url|escape:'javascript'}';
var order_analytics_sent = {$order->analytics_sent|intval};
var analytics_after_payment = {if $settings->sviat__analytics__after_payment}true{else}false{/if};
var order_paid = {if $order->paid}1{else}0{/if};
var order_value = parseFloat('{$order->total_price|escape:'javascript'}');
var order_shipping = {if !$order->separate_delivery}parseFloat('{$order->delivery_price|escape:'javascript'}'){else}0{/if};
var order_transaction_id = '{$order->id|escape:'javascript'}';
{* Ядро не зберігає код купона в замовленні, тож empty() на відсутньому полі
   мовчить. Параметр поїде сам, щойно поле з'явиться: тег purchase його читає. *}
{if !empty($order->coupon_code)}var order_coupon = '{$order->coupon_code|escape:'javascript'}';{/if}
{/if}
</script>
{else}
{* Копія сайту: події не йдуть ні з сервера, ні з браузера. Змінні лишаються — їх читає
   analytics.js у спільному бандлі, і неоголошена зупинила б скрипти інших модулів.
   Порожній маршрут вимикає гілки за маршрутом, зокрема purchase з його order_*. *}
<script>var ga4_analytics = false; var route_name = ''; var controller = '';</script>
{/if}
