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
    return route.fulfill({json:{ok:true,orders:filtered,summary:{orders:filtered.length,item_count:filtered.length*2,customer_total:filtered.reduce((sum,o)=>sum+(o.customer_total||o.merchandise_total),0),discount_total:filtered.length*20000},overview:{month:{start:'2026-09-01',orders:193,whatsapp:141,walk_in:52,customer_total:41812345},unpaid:{count:3,amount:1510000},queued:4},pagination:{page:1,per_page:50,total:filtered.length,total_pages:1},warnings:partial?['Counter sales unavailable. Totals only include dashboard orders.']:[]}});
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
 const status=(text)=>page.waitForFunction(t=>document.querySelector('[data-history-status]').textContent===t,text);
 await status('6 of 6 active orders');
 assert.equal(await page.locator('h1').textContent(),'Direct order history');
 // DirectHistory board: this month, customer totals, unpaid (amber edge while owed), queued.
 assert.equal(await page.locator('[data-history-overview="month_orders"]').textContent(),'193');
 assert.equal(await page.locator('[data-history-overview="month_split"]').textContent(),'WhatsApp 141 · walk-in 52');
 assert.equal(await page.locator('[data-history-overview="month_total"]').textContent(),'Rp 41.8M');
 assert.equal(await page.locator('[data-history-overview="unpaid_amount"]').textContent(),'Rp 1.51M');
 assert.equal(await page.locator('[data-history-overview="unpaid_count"]').textContent(),'3 orders waiting');
 assert(await page.locator('[data-history-unpaid-card]').evaluate(e=>e.classList.contains('is-warn')),'Unpaid tile is marked while money is owed');
 assert.equal(await page.locator('[data-history-overview="queued"]').textContent(),'4');
 const statusFilter=page.locator('[data-history-status-filter]');
 assert.deepEqual(await statusFilter.locator('option').allTextContents(),['All','Paid','Unpaid','Canceled','Queued']);
 const counter=page.locator('[data-counter-invoice]');
 assert.equal(await counter.locator('td.is-order small').textContent(),'Walk-in');
 assert.equal(await page.locator('.whatsapp-history-row button').count(),0,'History rows carry no actions; the order page holds them (DirectDialogs board)');
 assert.match(await counter.locator('td').nth(6).textContent(),/198\.000/,'Paid total includes tax');
 assert.equal(await counter.locator('td.is-items').textContent(),'2 items');
 assert.equal(await page.locator('.whatsapp-history-row').first().locator('.whatsapp-history-status').textContent(),'Shipped');
 // 4.0 design: status is text or a thin outline, never a fill.
 const tokens={dark:{mint:'rgb(94, 224, 166)',mintLine:'rgba(94, 224, 166, 0.4)',amber:'rgb(255, 181, 71)',red:'rgb(255, 107, 129)',card2:'rgb(34, 34, 34)',raise:'rgb(43, 43, 43)',ink:'rgb(237, 237, 237)',ink2:'rgb(168, 168, 168)'},
  light:{mint:'rgb(14, 143, 91)',mintLine:'rgba(14, 143, 91, 0.4)',amber:'rgb(168, 100, 0)',red:'rgb(212, 42, 72)',card2:'rgb(246, 246, 246)',raise:'rgb(233, 233, 233)',ink:'rgb(22, 22, 22)',ink2:'rgb(82, 82, 82)'}};
 for(const theme of ['dark','light']){
  const t=tokens[theme];
  await page.evaluate(t=>document.documentElement.dataset.adminTheme=t,theme);
  const paid=counter.locator('.whatsapp-history-payment-status');
  assert.equal(await paid.textContent(),'Paid');
  assert.equal(await paid.evaluate(e=>getComputedStyle(e).backgroundColor),'rgba(0, 0, 0, 0)','Paid stays outline only');
  assert.equal(await paid.evaluate(e=>getComputedStyle(e).color),t.mint);
  assert.equal(await paid.evaluate(e=>getComputedStyle(e).borderTopColor),t.mintLine,'Paid has a thin status border');
  const unpaid=page.locator('.whatsapp-history-payment-status.is-unpaid').first();
  assert.equal(await unpaid.textContent(),'Unpaid');
  assert.equal(await unpaid.evaluate(e=>getComputedStyle(e).backgroundColor),'rgba(0, 0, 0, 0)','Unpaid stays outline only');
  assert.equal(await unpaid.evaluate(e=>getComputedStyle(e).color),t.amber);
  const canceled=page.locator('.whatsapp-history-row.is-canceled');
  assert.equal(await canceled.count(),2,'Both cancellation states are marked');
  for(const row of await canceled.all()){
   assert.equal(await row.evaluate(e=>getComputedStyle(e).backgroundColor),'rgba(0, 0, 0, 0)','Canceled rows are not filled');
   assert.equal(await row.locator('td').first().evaluate(e=>getComputedStyle(e).boxShadow),'none','The board has no strip on canceled rows');
   assert.equal(await row.locator('.whatsapp-history-payment-status').textContent(),'Canceled');
   const archived=await row.evaluate(e=>e.classList.contains('is-archived'));
   assert.equal(await row.locator('.whatsapp-history-name').evaluate(e=>getComputedStyle(e).color),archived?t.ink2:t.ink,'Customer names stay legible (archived rows are dimmed)');
   await row.hover();
   await page.waitForFunction(c=>getComputedStyle(document.querySelector('.whatsapp-history-row.is-canceled:hover > td')).backgroundColor===c,t.card2);
   await row.focus();await page.mouse.move(0,0);
   assert.notEqual(await row.evaluate(e=>getComputedStyle(e).outlineStyle),'none','Focused row shows a focus ring');
   await row.evaluate(e=>e.blur());
  }
  const canceledStatus=page.locator('.whatsapp-history-row.is-canceled .whatsapp-history-status.cancelled');
  assert.equal(await canceledStatus.first().evaluate(e=>getComputedStyle(e).color),t.red,'Canceled fulfillment reads in red text');
  await page.screenshot({path:path.join(__dirname,`../verification/ui/direct-history-${theme}.png`)});
 }
 // Column heads sort the page: first click descending, second ascending, with aria-sort and the arrow.
 const totalHead=page.locator('[data-history-sort="total"]');
 await totalHead.click();
 assert.equal(await totalHead.evaluate(e=>e.closest('th').getAttribute('aria-sort')),'descending');
 assert.match(await page.locator('.whatsapp-history-row').first().locator('td').nth(6).textContent(),/198\.000/,'Largest customer total first');
 await totalHead.click();
 assert.equal(await totalHead.evaluate(e=>e.closest('th').getAttribute('aria-sort')),'ascending');
 assert.equal(await page.locator('[data-history-sort="created"]').evaluate(e=>e.closest('th').getAttribute('aria-sort')),'none');
 await counter.locator('a').click();
 const dialog=page.locator('[data-history-invoice-dialog]');
 await dialog.getByText('Coffee <sample>',{exact:true}).waitFor();
 assert.equal(await dialog.locator('sample').count(),0,'Product names escaped');
 assert.match(await dialog.textContent(),/Receipt WI-COUNTER/);
 assert.match(await dialog.textContent(),/paid by QRIS/);
 await page.screenshot({path:path.join(__dirname,'../verification/ui/direct-history-receipt.png')});
 await page.keyboard.press('Escape');assert.equal(await dialog.isVisible(),false);
 await counter.focus();await page.keyboard.press('Enter');await dialog.waitFor();await page.keyboard.press('Escape');
 await statusFilter.selectOption('paid');
 await status('2 of 2 active orders');
 assert.equal(await page.locator('.whatsapp-history-payment-status.is-paid').count(),2);
 assert.equal(new URL(page.url()).searchParams.get('status'),'paid');
 await page.reload();await status('2 of 2 active orders');
 assert.equal(await statusFilter.inputValue(),'paid');
 await statusFilter.selectOption('canceled');
 await page.waitForFunction(()=>document.querySelectorAll('.whatsapp-history-row.is-canceled').length===2);
 assert.equal(await page.locator('.whatsapp-history-row').count(),2);
 await statusFilter.selectOption('');
 await status('6 of 6 active orders');
 await page.locator('[data-history-channel-filter]').selectOption('walk_in');
 await status('2 of 2 active orders');
 assert.equal(new URL(page.url()).searchParams.get('channel'),'walk_in');
 await page.reload();await status('2 of 2 active orders');
 assert.equal(await page.locator('[data-history-channel-filter]').inputValue(),'walk_in');
 await page.locator('[data-history-channel-filter]').selectOption('whatsapp');
 await status('4 of 4 active orders');
 await statusFilter.selectOption('unpaid');
 await status('2 of 2 active orders');
 // Pay-later orders are marked paid on their order page (DirectDialogs board): the row opens it.
 const unpaidRow=page.locator('.whatsapp-history-row',{hasText:'WAEXEC-SAMPLE'});
 assert.equal(await unpaidRow.getAttribute('data-order-url'),'../whatsapp-order/?order=WAEXEC-SAMPLE');
 assert.deepEqual(posts,[],'The ledger never writes');
 partial=true;await statusFilter.selectOption('');await page.locator('[data-history-channel-filter]').selectOption('all');
 await page.waitForFunction(()=>document.querySelector('[data-history-status]').textContent.includes('Partial results'));
 assert(await page.locator('[data-history-error]').isVisible());
 await page.setViewportSize({width:390,height:844});
 assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Mobile ledger does not overflow the page');
 await page.screenshot({path:path.join(__dirname,'../verification/ui/direct-history-mobile.png')});
 assert.deepEqual(errors,[]);
 console.log('PASS: board tiles, combined history labels, exact counter totals, sortable columns, receipt dialog and escaping, persisted channel/payment filters, outlined paid/unpaid/canceled status, canceled rows hover/focus, no row actions, source warning, light/dark/mobile.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
