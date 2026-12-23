(()=> {
 const $=s=>document.querySelector(s),toast=t=>{const el=$('#toast');if(!el)return;el.textContent=t;el.classList.add('show');setTimeout(()=>el.classList.remove('show'),3500)};
 async function api(action,data={}){const r=await fetch('api.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':window.CWAI.csrf},body:JSON.stringify({action,...data})});const j=await r.json();if(!r.ok||!j.ok)throw Error(j.error||'Erreur');return j}
 const open=id=>$('#'+id)?.classList.add('open'),close=()=>document.querySelectorAll('.modal.open').forEach(m=>m.classList.remove('open'));
 document.querySelectorAll('[data-modal]').forEach(b=>b.addEventListener('click',()=>open(b.dataset.modal)));
 document.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',close));
 document.querySelectorAll('.modal').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)close()}));document.addEventListener('keydown',e=>{if(e.key==='Escape')close()});
 let pendingEmail='';
 async function form(id,action,success){const f=$('#'+id);if(!f)return;f.addEventListener('submit',async e=>{e.preventDefault();const b=f.querySelector('button');b.disabled=true;try{const data=Object.fromEntries(new FormData(f));const r=await api(action,data);if(r.needs_verification){pendingEmail=r.email;close();open('verifyModal');toast(r.message)}else{if(success)success(r);else{toast(r.message||'Terminé');setTimeout(()=>location.reload(),500)}}}catch(err){toast(err.message)}finally{b.disabled=false}})}
 form('registerForm','register');form('loginForm','login');
 $('#verifyForm')?.addEventListener('submit',async e=>{e.preventDefault();try{await api('verify',{email:pendingEmail,code:new FormData(e.target).get('code')});toast('Adresse vérifiée');setTimeout(()=>location.reload(),500)}catch(err){toast(err.message)}});
 $('#resendCode')?.addEventListener('click',async()=>{try{await api('resend_code',{email:pendingEmail});toast('Code renvoyé')}catch(err){toast(err.message)}});
 $('#logoutBtn')?.addEventListener('click',async()=>{try{await api('logout');location.reload()}catch(err){toast(err.message)}});
 const showProject=()=>open('projectModal');$('#newProjectBtn')?.addEventListener('click',showProject);$('#emptyCreateBtn')?.addEventListener('click',showProject);
 $('#projectForm')?.addEventListener('submit',async e=>{e.preventDefault();try{await api('create_project',Object.fromEntries(new FormData(e.target)));location.reload()}catch(err){toast(err.message)}});
 let active=0;document.querySelectorAll('.open-project').forEach(b=>b.addEventListener('click',async()=>{active=Number(b.dataset.id);$('#chatTitle').textContent=b.closest('.project').querySelector('h3').textContent;$('#chatLog').innerHTML='';open('chatModal');try{const r=await api('project_history',{project_id:active});r.messages.forEach(m=>append(m.role,m.content));if(!r.messages.length)append('assistant','Présente-moi ton idée. Je vais l’analyser et proposer une organisation du travail.')}catch(err){toast(err.message)}}));
 function append(role,text){const el=document.createElement('div');el.className='message '+(role==='user'?'user':'assistant');el.textContent=text;$('#chatLog').append(el);$('#chatLog').scrollTop=$('#chatLog').scrollHeight}
 $('#chatForm')?.addEventListener('submit',async e=>{e.preventDefault();const input=e.target.elements.message,msg=input.value.trim();if(!msg)return;append('user',msg);input.value='';const b=e.target.querySelector('button');b.disabled=true;try{const r=await api('project_chat',{project_id:active,message:msg});append('assistant',r.answer);toast('Réponse via '+r.model)}catch(err){toast(err.message)}finally{b.disabled=false}});
 $('#refreshModelsBtn')?.addEventListener('click',async()=>{const el=$('#modelStatus');el.textContent='Chargement…';try{const r=await api('models');el.textContent=r.count+' modèle(s) gratuit(s) détecté(s).'}catch(err){el.textContent=err.message}});
})();
