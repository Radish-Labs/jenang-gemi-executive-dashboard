const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
const base='http://127.0.0.1:4180';
const common={status:'FULFILLED',payment_status:'paid',payment_method:'bank',customer:{name:'Sample customer',phone:'08123456789'},item_count:2,merchandise_total:180000,discount_total:20000,shipping_cost:0,created_at:'2026-09-09T01:00:00Z',can_archive:true};
const orders=[{...common,order_id:'WAEXEC-SAMPLE',sales_channel:'whatsapp',source:'dashboard',pay_later:true,payment_status:'unpaid',can_confirm_payment:true},
 {...common,order_id:'WALKIN-SAMPLE',sales_channel:'walk_in',source:'dashboard'},
 {...common,order_id:'WI-COUNTER',sales_channel:'walk_in',source:'counter',customer_total:198000,tax:18000,payment_method:'QRIS',can_archive:false,can_confirm_payment:false},
 {...common,order_id:'WA-CANCELED',sales_channel:'whatsapp',source:'dashboard',status:'CANCELLED',payment_status:'canceled'},
 {...common,order_id:'WA-PAYMENT-CANCELED',sales_channel:'whatsapp',source:'dashboard',payment_status:'canceled',archived:true},
 {...common,order_id:'WA-UNPAID',sales_channel:'whatsapp',source:'dashboard',status:'PENDING_PUBLISH',payment_status:'unpaid'}];
let partial=false;
(async()=>{
 const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:1600,height:1000}});const errors=[],requests=[],posts=[];
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{
  const req=route.request(),url=new URL(req.url());
  if(url.origin!==base)return route.abort();
  if(url.pathname==='/api/whatsapp-orders/'){
   const action=url.searchParams.get('action');requests.push(url.searchParams);
   if(action==='history'){
    assert.equal(url.searchParams.get('include_walk_ins'),'1');
    const channel=url.searchParams.get('channel')||'all';
    const status=url.searchParams.get('status')||'';
    const filtered=orders.filter(o=>(channel==='all'||o.sales_channel===channel)&&(!status||o.payment_status===status));
    return route.fulfill({json:{ok:true,orders:filtered,summary:{orders:filtered.length,item_count:filtered.length*2,customer_total:filtered.reduce((sum,o)=>sum+(o.customer_total||o.merchandise_total),0),discount_total:filtered.length*20000},pagination:{page:1,per_page:50,total:filtered.length,total_pages:1},warnings:partial?['Counter sales unavailable. Totals only include dashboard orders.']:[]}});
   }
   if(action==='walk_in_invoice'){
    assert.equal(url.searchParams.get('invoice'),'WI-COUNTER');
    return route.fulfill({json:{ok:true,invoice:{...orders[2],items:[{sku:'COFFEE',product_name:'Coffee <sample>',quantity:2,unit_price:100000,discount_total:20000,line_total:180000}]}}});
   }
   if(req.method()==='POST'){posts.push(req.postDataJSON());orders[0]={...orders[0],payment_status:'paid',can_confirm_payment:false};return route.fulfill({json:{ok:true,order:orders[0]}});}
  }
  return route.continue();
 });
 await page.goto(base+'/whatsapp-order-history/');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='6 orders found');
 assert.equal(await page.locator('h1').textContent(),'Direct order history');
 const statusFilter=page.locator('[data-history-status-filter]');
 assert.deepEqual(await statusFilter.locator('option').allTextContents(),['All','Paid','Unpaid','Canceled','Queued']);
 const counter=page.locator('[data-counter-invoice]');
 assert.match(await counter.textContent(),/Walk-in · Counter/);
 assert.equal(await counter.locator('[data-history-archive],.whatsapp-history-archived-mark,[data-history-confirm-payment]').count(),0);
 assert.match(await counter.locator('td').nth(6).textContent(),/198\.000/,'Paid total includes tax');
 // 4.0 design: status is text or a thin outline, never a fill; canceled rows keep a thin red strip.
 const tokens={dark:{mint:'rgb(94, 224, 166)',mintLine:'rgba(94, 224, 166, 0.4)',amber:'rgb(255, 181, 71)',red:'rgb(255, 107, 129)',card2:'rgb(34, 34, 34)',raise:'rgb(43, 43, 43)',ink:'rgb(237, 237, 237)',ink2:'rgb(168, 168, 168)'},
  light:{mint:'rgb(14, 143, 91)',mintLine:'rgba(14, 143, 91, 0.4)',amber:'rgb(168, 100, 0)',red:'rgb(212, 42, 72)',card2:'rgb(246, 246, 246)',raise:'rgb(233, 233, 233)',ink:'rgb(22, 22, 22)',ink2:'rgb(82, 82, 82)'}};
 for(const theme of ['dark','light']){
  const t=tokens[theme];
  await page.evaluate(t=>document.documentElement.dataset.adminTheme=t,theme);
  const paid=counter.locator('.whatsapp-history-payment-status');
  assert.equal(await paid.evaluate(e=>getComputedStyle(e).backgroundColor),'rgba(0, 0, 0, 0)','Paid stays outline only');
  assert.equal(await paid.evaluate(e=>getComputedStyle(e).color),t.mint);
  assert.equal(await paid.evaluate(e=>getComputedStyle(e).borderTopColor),t.mintLine,'Paid has a thin status border');
  const unpaid=page.locator('.whatsapp-history-payment-status.is-unpaid').first();
  assert.equal(await unpaid.evaluate(e=>getComputedStyle(e).backgroundColor),'rgba(0, 0, 0, 0)','Unpaid stays outline only');
  assert.equal(await unpaid.evaluate(e=>getComputedStyle(e).color),t.amber);
  const markPaid=page.locator('[data-history-confirm-payment]');
  await page.waitForFunction(c=>getComputedStyle(document.querySelector('[data-history-confirm-payment]')).backgroundColor===c,t.card2,{timeout:3000}).catch(()=>{});
  assert.equal(await markPaid.evaluate(e=>getComputedStyle(e).backgroundColor),t.card2,'Mark paid is a secondary button');
  assert.equal(await markPaid.evaluate(e=>getComputedStyle(e).color),t.ink);
  await markPaid.hover();
  await page.waitForFunction(c=>getComputedStyle(document.querySelector('[data-history-confirm-payment]')).backgroundColor===c,t.raise);
  await markPaid.focus();
  assert.equal(await markPaid.evaluate(e=>getComputedStyle(e).color),t.ink);
  await markPaid.evaluate(e=>e.blur());await page.mouse.move(0,0);
  const canceled=page.locator('.whatsapp-history-row.is-canceled');
  assert.equal(await canceled.count(),2,'Both cancellation states highlight their row');
  for(const row of await canceled.all()){
   assert.equal(await row.evaluate(e=>getComputedStyle(e).backgroundColor),'rgba(0, 0, 0, 0)','Canceled rows are not filled');
   assert.match(await row.locator('td').first().evaluate(e=>getComputedStyle(e).boxShadow),new RegExp(t.red.replace(/[()]/g,'\\$&')+'.*inset|inset.*'+t.red.replace(/[()]/g,'\\$&')),'Canceled rows keep a thin red strip');
   const archived=await row.evaluate(e=>e.classList.contains('is-archived'));
   for(const text of await row.locator('td.is-customer strong').all()) assert.equal(await text.evaluate(e=>getComputedStyle(e).color),archived?t.ink2:t.ink,'Canceled customer names stay legible (archived rows are dimmed)');
   await row.hover();
   await page.waitForFunction(c=>getComputedStyle(document.querySelector('.whatsapp-history-row.is-canceled:hover > td')).backgroundColor===c,t.card2);
   await row.focus();await page.mouse.move(0,0);
   assert.notEqual(await row.evaluate(e=>getComputedStyle(e).outlineStyle),'none','Focused canceled row shows a focus ring');
   await row.evaluate(e=>e.blur());
  }
  const canceledStatus=page.locator('.whatsapp-history-row.is-canceled .whatsapp-history-status.cancelled');
  if(await canceledStatus.count()) assert.equal(await canceledStatus.first().evaluate(e=>getComputedStyle(e).color),t.red,'Canceled fulfillment reads in red text');
  await page.screenshot({path:path.join(__dirname,`../verification/ui/direct-history-${theme}.png`)});
 }
 await counter.locator('a').click();
 const dialog=page.locator('[data-history-invoice-dialog]');
 await dialog.getByText('Coffee <sample>',{exact:true}).waitFor();
 assert.equal(await dialog.locator('sample').count(),0,'Product names escaped');
 assert.match(await dialog.textContent(),/QRIS/);
 await page.screenshot({path:path.join(__dirname,'../verification/ui/direct-history-receipt.png')});
 await page.keyboard.press('Escape');assert.equal(await dialog.isVisible(),false);
 await counter.focus();await page.keyboard.press('Enter');await dialog.waitFor();await page.keyboard.press('Escape');
 await statusFilter.selectOption('paid');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='2 orders found');
 assert.equal(await page.locator('.whatsapp-history-payment-status.is-paid').count(),2);
 assert.equal(new URL(page.url()).searchParams.get('status'),'paid');
 await page.reload();await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='2 orders found');
 assert.equal(await statusFilter.inputValue(),'paid');
 await statusFilter.selectOption('canceled');
 await page.waitForFunction(()=>document.querySelectorAll('.whatsapp-history-row.is-canceled').length===2);
 assert.equal(await page.locator('.whatsapp-history-row').count(),2);
 await statusFilter.selectOption('');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='6 orders found');
 await page.locator('[data-history-channel-filter]').selectOption('walk_in');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='2 orders found');
 assert.equal(new URL(page.url()).searchParams.get('channel'),'walk_in');
 await page.reload();await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='2 orders found');
 assert.equal(await page.locator('[data-history-channel-filter]').inputValue(),'walk_in');
 await page.locator('[data-history-channel-filter]').selectOption('whatsapp');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='4 orders found');
 await statusFilter.selectOption('unpaid');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='2 orders found');
 await page.locator('[data-history-confirm-payment]').click();
 assert(await page.locator('[data-history-payment-dialog]').isVisible());await page.locator('[data-history-payment-confirm]').click();
 await page.waitForFunction(()=>!document.querySelector('[data-history-payment-dialog]').open);
 assert.deepEqual(posts,[{order_id:'WAEXEC-SAMPLE',payment_method:'bank'}]);
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent==='1 order found');
 assert.equal(await page.locator('[data-history-confirm-payment]').count(),0,'Paid order leaves the Unpaid view after confirmation');
 await page.locator('[data-history-archive]').focus();await page.keyboard.press('Enter');
 assert(await page.locator('[data-history-archive-dialog]').isVisible(),'Keyboard opens archive dialog instead of navigating');await page.keyboard.press('Escape');
 partial=true;await statusFilter.selectOption('');await page.locator('[data-history-channel-filter]').selectOption('all');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent.includes('Partial results'));
 assert(await page.locator('[data-history-error]').isVisible());
 await page.setViewportSize({width:390,height:844});
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile ledger does not overflow the page');
 await page.screenshot({path:path.join(__dirname,'../verification/ui/direct-history-mobile.png')});
 assert.deepEqual(errors,[]);
 console.log('PASS: combined history labels, exact counter totals, receipt dialog and escaping, persisted channel/payment filters, outlined paid/unpaid status and secondary Mark paid, red-strip canceled rows including hover/focus, payment filter refresh, original payment/archive controls, source warning, light/dark/mobile.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
