<style>
.ai-page{max-width:900px;margin:auto;padding-bottom:80px}#aiWidgetToggle,#aiWidgetToggleFallback{display:none!important}.ai-hero{padding:28px;border-radius:24px;color:#fff;background:linear-gradient(125deg,color-mix(in srgb,var(--c-primary) 35%,#0f172a),color-mix(in srgb,var(--c-primary) 30%,#172554));box-shadow:0 18px 40px color-mix(in srgb,var(--c-primary) 24%,transparent)}
.bdoz-dashboard main .ai-hero h1{color:#fff;font-size:clamp(1.6rem,4vw,2.2rem);font-weight:800;margin:8px 0}.ai-hero p{max-width:620px;line-height:1.55}.ai-badge{display:inline-block;padding:5px 10px;border:1px solid #ffffff70;border-radius:99px;font-size:.75rem;font-weight:700}
.ai-chat-card{margin-top:20px;padding:20px;border:1px solid #dbe5f1;border-radius:24px;background:#fff;box-shadow:0 18px 45px #0f172a10}.ai-history{min-height:290px;max-height:55vh;overflow:auto;display:flex;flex-direction:column;gap:12px;padding:8px}.ai-welcome{margin:auto;max-width:390px;text-align:center;color:#475569}.ai-welcome strong{display:block;color:#0f172a;font-size:1.15rem;margin-bottom:8px}.ai-bubble{max-width:85%;padding:12px 16px;border-radius:18px;white-space:pre-line;overflow-wrap:anywhere;line-height:1.5}.ai-bubble-user{align-self:flex-end;background:color-mix(in srgb,var(--c-primary) 35%,#0f172a);color:#fff}.ai-bubble-assistant{align-self:flex-start;background:#f1f5f9;color:#0f172a}.ai-form{display:flex;gap:10px;margin-top:16px}.ai-form input{min-width:0;flex:1;padding:13px 15px}.ai-form button{padding:12px 22px;background:color-mix(in srgb,var(--c-primary) 35%,#0f172a);color:white;border:0;border-radius:12px;font-weight:700}.ai-form button:disabled{opacity:.6;cursor:wait}.ai-hint{margin:12px 4px 0;font-size:.75rem;color:#64748b}
html.dark .ai-chat-card{background:#1e293b;border-color:#334155}html.dark .ai-welcome{color:#cbd5e1}html.dark .ai-welcome strong{color:#f8fafc}html.dark .ai-bubble-assistant{background:#334155;color:#f8fafc}
@media(max-width:480px){.ai-hero{padding:22px}.ai-chat-card{padding:14px}.ai-form button{padding:12px}}
</style>
<section class="ai-page">
  <div class="ai-hero"><span class="ai-badge">YOUR DIGITAL ASSISTANT</span>
    <h1><?= e(setting('brand_short')) ?> AI Assistant</h1>
    <p>Get quick answers about your balances, bundle prices, withdrawals and personal order status. Personal answers are read-only.</p>
  </div>
  <div class="ai-chat-card">
    <div id="ai-history" class="ai-history" role="log" aria-live="polite">
      <div id="ai-welcome" class="ai-welcome"><strong>How can I help you today?</strong>Try asking about your wallet balance or pending orders.</div>
    </div>
    <form id="ai-form" class="ai-form" method="post">
      <?= csrf_field() ?>
      <input id="ai-message" name="message" maxlength="2000" aria-label="Message AI Assistant" placeholder="Type your question..." required>
      <button type="submit">Send</button>
    </form>
    <p class="ai-hint">Please don't share passwords, credentials or sensitive personal information.</p>
  </div>
</section>
<script>
(()=>{
 const form=document.getElementById('ai-form'), history=document.getElementById('ai-history'), input=document.getElementById('ai-message'), button=form.querySelector('button');
 function append(text,type){document.getElementById('ai-welcome')?.remove();const bubble=document.createElement('div');bubble.className='ai-bubble ai-bubble-'+type;bubble.textContent=text;history.appendChild(bubble);history.scrollTop=history.scrollHeight}
 form.addEventListener('submit',async e=>{
  e.preventDefault();const message=input.value.trim();if(!message)return;
  append(message,'user');input.value='';button.disabled=true;
  try {
   const response=await fetch('/ai-chat/api',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':<?= json_encode(csrf_token()) ?>},body:JSON.stringify({message})});
   const data=await response.json();append(data.answer||data.error||data.message||(response.ok?'No answer was returned.':'The assistant is unavailable. Please try again.'),'assistant');
  } catch(error) { console.error('AI request failed:',error);append('Could not reach the assistant. Please try again.','assistant'); }
  finally {button.disabled=false;input.focus()}
 });
})();
</script>
