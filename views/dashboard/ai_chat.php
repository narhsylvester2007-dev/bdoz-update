<div class="max-w-3xl">
  <h1 class="text-2xl font-bold mb-2">BDOZ AI Assistant</h1>
  <p class="text-slate-500 mb-6">Ask about balances, bundle prices, withdrawals and your own order status. Personal answers are read-only.</p>
  <div id="ai-history" class="rounded-2xl border border-slate-200 bg-white p-4 min-h-72 space-y-3"></div>
  <form id="ai-form" class="mt-4 flex gap-2" method="post">
    <?= csrf_field() ?>
    <input id="ai-message" name="message" maxlength="2000" class="flex-1 rounded-xl border border-slate-200 px-4 py-3" placeholder="Ask BDOZ AI..." required>
    <button class="rounded-xl bg-blue-600 px-5 py-3 font-bold text-white" type="submit">Send</button>
  </form>
</div>
<script>
const form=document.getElementById('ai-form'), history=document.getElementById('ai-history');
form.addEventListener('submit',async e=>{
 e.preventDefault(); const input=document.getElementById('ai-message'); const message=input.value.trim(); if(!message)return;
 history.insertAdjacentHTML('beforeend','<div class="rounded-xl bg-slate-100 p-3 ml-12">'+message.replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]))+'</div>');
 input.value='';
 const response=await fetch('/ai-chat/api',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':<?= json_encode(csrf_token()) ?>},body:JSON.stringify({message})}); const data=await response.json();
 history.insertAdjacentHTML('beforeend','<div class="rounded-xl border border-blue-100 bg-blue-50 p-3 mr-12 whitespace-pre-line">'+(data.answer||data.error||'AI is unavailable').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]))+'</div>');
});
</script>
