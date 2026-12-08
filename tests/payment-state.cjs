// Real polling code with deterministic DOM/HTTP fixtures; no database.
const fs=require('node:fs'), vm=require('node:vm'), assert=require('node:assert/strict');
function page(state,payment,receipt,expires='2026-11-02 10:06:00',options={}) {
    const nodes=Object.fromEntries(['data-countdown','data-wait-message','data-payment-expired','data-payment-reconcile','data-payment-status-error','.stryke-bottom-bar','.stryke-countdown-banner']
        .map(k=>[k,{hidden:true,textContent:'',style:{}}]));
    const heading={textContent:''},description={textContent:''};
    const result={hidden:true,querySelector:s=>s==='[data-result-title]'?heading:description};
    nodes['data-payment-result']=result;
    const pending={hidden:false},timers=new Map(),timeouts=new Map(),calls=[],navigation=[];
    const events=new Map(), visibilityEvents=new Map(), queued=[];
    let elapsed=0,timerId=0,response={state,payment_status:payment,receipt_submitted:receipt,now:'2026-11-02T10:01:00+07:00',expires};
    let barrier;
    const waiting={dataset:{now:'2026-11-02T10:00:00+07:00',expires,state,statusUrl:'/status',expireUrl:'/expire',bookingId:'1',paymentStatus:payment,receiptSubmitted:receipt?'1':'0'},
        querySelector:s=>nodes[s.replace(/^\[|\]$/g,'')]||null,querySelectorAll:()=>[pending]};
    Object.assign(waiting.dataset,options);
    const context=vm.createContext({
        document:{querySelector:s=>s==='[data-booking-wait]'?waiting:(s==='input[name="_token"]'?{value:'test-csrf'}:null),addEventListener:(name,fn)=>visibilityEvents.set(name,fn)},
        window:{addEventListener:(name,fn)=>events.set(name,fn),location:{replace:url=>navigation.push(url)}},
        performance:{now:()=>elapsed},Date,FormData,AbortController,
        setInterval:(fn,ms)=>{timers.set(++timerId,{fn,ms});return timerId;},clearInterval:id=>timers.delete(id),
        setTimeout:(fn,ms)=>{timeouts.set(++timerId,{fn,at:elapsed+ms});return timerId;},clearTimeout:id=>timeouts.delete(id),
        fetch:async(url,request)=>{
            calls.push({url,options:request});
            if (queued.length) return queued.shift()(request);
            if (barrier) await barrier;
            return {ok:true,json:async()=>response};
        }
    });
    const run=()=>vm.runInContext(fs.readFileSync('public/assets/js/booking.js','utf8'),context);
    run();
    return {result,heading,pending,nodes,timers,timeouts,calls,navigation,run,set:value=>{response={...response,...value};},
        enqueue:fn=>queued.push(fn),event:(name,event)=>events.get(name)(event),visible:()=>visibilityEvents.get('visibilitychange')(),
        advance:ms=>{elapsed+=ms;for(const [id,timer] of timeouts) if(timer.at<=elapsed){timeouts.delete(id);timer.fn();}},
        pauseResponse:()=>{let release;barrier=new Promise(resolve=>{release=resolve;});return ()=>{release();barrier=null;};},
        tick:()=>[...timers.values()].find(t=>t.ms===1000).fn(),
        poll:()=>[...timers.values()].find(t=>t.ms===5000).fn()};
}
const watchdog=setTimeout(()=>{throw new Error('Polling regression did not finish');},5000);
(async()=>{
    const p=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    assert(!p.pending.hidden);
    p.set({payment_status:'THANH_CONG'});await p.poll();
    assert(p.result.hidden&&p.pending.hidden,'recorded payment alone never confirms or offers more payment');
    p.set({state:'CHO_XAC_NHAN',payment_status:'CHO_THANH_TOAN',receipt_submitted:true});await p.poll();
    assert(!p.result.hidden&&p.heading.textContent==='Gửi minh chứng thành công!');
    assert(p.calls.every(c=>c.url!=='/expire'));
    p.set({state:'DA_XAC_NHAN',payment_status:'THANH_CONG'});await p.poll();
    assert(p.heading.textContent==='Thanh toán thành công!'&&!p.result.hidden);
    assert.equal(p.timers.size,0);
    for(const state of ['HET_HAN','DA_HUY']){
        const ended=page(state,'CHO_THANH_TOAN',true);
        assert(ended.result.hidden&&!ended.nodes['data-payment-expired'].hidden,'old receipt cannot revive '+state);
        assert.equal(ended.calls.length,0);
    }
    const review=page('CHO_XAC_NHAN','CHO_THANH_TOAN',true,'2026-10-01 10:06:00');
    assert(!review.result.hidden&&review.calls.length===0,'overdue receipt review never expires');
    const expiry=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false,'2026-10-01 10:06:00');
    assert(expiry.nodes['data-payment-expired'].hidden,'clock alone cannot declare server state expired');
    assert.equal(expiry.calls[0].url,'/expire');assert.equal(expiry.calls[0].options.body.get('_token'),'test-csrf');
    const missing=page('DA_XAC_NHAN','CHO_THANH_TOAN',false);
    assert(missing.result.hidden,'booking alone cannot assert verified payment');
    console.log('PASS: payment/receipt polling and expiry guards.');
    const slow=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    const release=slow.pauseResponse();
    const first=slow.poll();
    try {
        await slow.poll();
        assert.equal(slow.calls.length,1,'BK-02 no overlapping requests');
        assert([...slow.timers.values()].some(timer=>timer.ms===5000),'BK-02 PR 1B: slow response must not stop future polling');
    } finally {
        release();
        await first;
    }
    console.log('PASS: delayed response keeps periodic checks running.');

    await slow.poll();
    assert.equal(slow.calls.length,2,'polling continues after the slow response settles');
    assert.equal(slow.timeouts.size,0,'completed requests clear their timeout');
    slow.run();
    assert.equal([...slow.timers.values()].filter(timer=>timer.ms===5000).length,1,'initialization is idempotent');

    const recovery=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    const statusError=recovery.nodes['data-payment-status-error'];
    for(const fail of [
        ()=>{throw new TypeError('offline');},
        ()=>({ok:false,status:500}),
        ()=>({ok:true,json:async()=>{throw new SyntaxError('HTML');}}),
        ()=>({ok:true,json:async()=>({state:'DA_HUY'})}),
        ()=>({ok:true,json:async()=>({state:'UNKNOWN',payment_status:'HUY',receipt_submitted:false,
            now:'2026-11-02T10:01:00+07:00',expires:'2026-11-02 10:06:00'})})
    ]) {
        recovery.enqueue(fail);
        await recovery.poll();
        assert(!statusError.hidden&&recovery.result.hidden&&!recovery.pending.hidden);
        const last=recovery.calls.length;
        recovery.tick();
        assert(!statusError.hidden,'countdown does not overwrite the transport notice');
        await recovery.visible();
        assert.equal(recovery.calls.length,last,'extra triggers respect the retry delay after errors');
        recovery.advance(5000);
        await recovery.event('online');
        assert(statusError.hidden&&recovery.calls.length===last+1,'status checking recovers after a transient error');
    }
    let bodyStarted;
    const started=new Promise(resolve=>{bodyStarted=resolve;});
    recovery.enqueue(({signal})=>({ok:true,json:()=>new Promise((resolve,reject)=>{
        signal.addEventListener('abort',()=>reject(signal.reason),{once:true});
        bodyStarted();
    })}));
    const timedOut=recovery.poll();
    await started;
    recovery.advance(12000);
    await timedOut;
    assert(recovery.calls.at(-1).options.signal.aborted&&!statusError.hidden,'timeout also bounds reading the response body');
    recovery.advance(5000);
    await recovery.poll();
    assert(statusError.hidden&&recovery.timeouts.size===0,'request slot is reusable after timeout');
    console.log('PASS: retry and recovery after offline, timeout, HTTP 500, and invalid payloads.');

    for(const state of ['HET_HAN','DA_HUY']) {
        const ended=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
        ended.set({state,payment_status:state==='DA_HUY'?'HUY':'HET_HAN'});
        await ended.poll();
        assert(!ended.nodes['data-payment-expired'].hidden&&ended.timers.size===0);
    }
    const incomplete=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    incomplete.set({state:'DA_XAC_NHAN'});
    await incomplete.poll();
    assert(incomplete.result.hidden&&incomplete.timers.size===1,'confirmation without verified payment keeps polling');
    incomplete.set({payment_status:'THANH_CONG'});
    await incomplete.poll();
    assert(!incomplete.result.hidden&&incomplete.timers.size===0);

    const deadline=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    deadline.enqueue(()=>({ok:true,json:async()=>({state:'HET_HAN'})}));
    let finishStatus;
    deadline.enqueue(()=>new Promise(resolve=>{finishStatus=resolve;}));
    deadline.advance(360000);
    deadline.tick();
    await deadline.poll();
    await new Promise(setImmediate);
    assert.deepEqual(deadline.calls.map(call=>call.url),['/expire','/status']);
    assert(deadline.nodes['data-payment-expired'].hidden,'neither the clock nor a partial expiry response decides the UI');
    finishStatus({ok:true,json:async()=>({state:'DA_XAC_NHAN',payment_status:'THANH_CONG',receipt_submitted:true,
        now:'2026-11-02T10:06:00+07:00',expires:'2026-11-02 10:06:00'})});
    await new Promise(setImmediate);
    assert(!deadline.result.hidden&&deadline.timers.size===0,'full verified status wins at the deadline');
    const activeAtDeadline=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false,undefined,{now:'2026-11-02T10:05:59+07:00'});
    const releasePending=activeAtDeadline.pauseResponse();
    const pendingAtDeadline=activeAtDeadline.poll();
    activeAtDeadline.advance(1000);
    activeAtDeadline.tick();
    assert.equal(activeAtDeadline.calls.length,1,'countdown does not send expiry alongside an in-flight status request');
    releasePending();
    await pendingAtDeadline;
    activeAtDeadline.set({state:'HET_HAN',payment_status:'HET_HAN'});
    await activeAtDeadline.poll();
    assert.deepEqual(activeAtDeadline.calls.map(call=>call.url),['/status','/expire','/status']);
    console.log('PASS: deadline verification, terminal outcomes, and financial confirmation guards.');

    const stale=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    let finishStale;
    stale.enqueue(()=>new Promise(resolve=>{finishStale=resolve;}));
    const old=stale.poll();
    stale.event('pagehide');
    assert(stale.calls[0].options.signal.aborted&&stale.timers.size===0);
    finishStale({ok:true,json:async()=>({state:'DA_HUY',payment_status:'HUY',receipt_submitted:false,
        now:'2026-11-02T10:01:00+07:00',expires:'2026-11-02 10:06:00'})});
    await old;
    assert(stale.nodes['data-payment-expired'].hidden&&stale.timeouts.size===0,'late response from an aborted page cannot change the UI');
    stale.set({state:'DA_XAC_NHAN',payment_status:'THANH_CONG'});
    stale.event('pageshow',{persisted:true});
    await new Promise(setImmediate);
    assert(!stale.result.hidden&&stale.timers.size===0,'restored page fetches the current terminal state');

    const tabA=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    const tabB=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false);
    for(const tab of [tabA,tabB]) {
        tab.set({state:'DA_XAC_NHAN',payment_status:'THANH_CONG'});
        await tab.poll();
        assert(!tab.result.hidden&&tab.calls.length===1&&!tab.calls[0].options.method&&tab.timers.size===0);
    }
    const confirmedReload=page('DA_XAC_NHAN','THANH_CONG',true);
    assert(!confirmedReload.result.hidden&&confirmedReload.calls.length===0&&confirmedReload.timers.size===0);
    const pendingReload=page('CHO_THANH_TOAN','CHO_THANH_TOAN',false,undefined,{now:'2026-11-02T10:04:00+07:00'});
    assert.equal(pendingReload.nodes['data-countdown'].textContent,'02:00','refresh starts with the remaining time from the server');
    await pendingReload.poll();
    assert.equal(pendingReload.nodes['data-countdown'].textContent,'02:00','an older server timestamp cannot add time to the countdown');
    const resultPage=page('CHO_XAC_NHAN','CHO_THANH_TOAN',true,undefined,{resultPage:'1',waitUrl:'/wait'});
    resultPage.set({payment_status:'CAN_DOI_SOAT'});
    await resultPage.poll();
    assert.deepEqual(resultPage.navigation,['/wait'],'result page transitions to reconciliation using server state');
    console.log('PASS: independent tabs, confirmed refresh, reconciliation, and page lifecycle guards.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>clearTimeout(watchdog));
