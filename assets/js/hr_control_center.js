document.addEventListener('DOMContentLoaded',()=>{
    console.log('HR Control Center JS loaded - All sections visible by default');
    function setupPagination(id,n=10){
     let t=document.getElementById(id);if(!t)return;
     let b=t.querySelector('tbody'),
      r=[...b.querySelectorAll('tr')].filter(x=>!(x.cells.length==1&&x.cells[0].colSpan));
     if(r.length<=n)return;
     let p=1,m=Math.ceil(r.length/n),
      c=document.createElement('div');c.className='pagination-container';
      c.style.cssText='display:flex;justify-content:space-between;align-items:center;margin-top:1rem;padding:1rem 0;border-top:1px solid var(--muted-border-color);';
     let i=document.createElement('div');i.style.cssText='color:var(--muted-color);font-size:.9rem;';
     let g=document.createElement('div');g.style.cssText='display:flex;gap:.5rem;align-items:center;';
     c.append(i,g);t.parentNode.insertBefore(c,t.nextSibling);
     function show(s){
      let a=(s-1)*n,e=a+n;
      r.forEach((x,y)=>x.style.display=y>=a&&y<e?'':'none');
      i.innerHTML=`<i class="fa-solid fa-info-circle" style="margin-right:.5rem;"></i>${a+1}-${Math.min(e,r.length)} / ${r.length} kayıt`;
      g.innerHTML='';
      ['prev','next'].forEach(d=>{
       let o=document.createElement('button');
       o.innerHTML=d=='prev'?'<i class="fa-solid fa-chevron-left"></i>':'<i class="fa-solid fa-chevron-right"></i>';
       o.className='button secondary outline';o.style.cssText='padding:.5rem .75rem;font-size:.8rem;';
       o.disabled=d=='prev'?s==1:s==m;
       o.onclick=()=>{let q=d=='prev'?s-1:s+1;if(q>=1&&q<=m)p=q,show(p)};
       g.append(o)
      });
      let u=Math.max(1,s-2),v=Math.min(m,u+4);
      for(let y=u;y<=v;y++){let o=document.createElement('button');o.textContent=y;
       o.className=y==s?'button primary':'button secondary outline';
       o.style.cssText='padding:.5rem .75rem;font-size:.8rem;min-width:2.5rem;';
       o.onclick=()=>{p=y;show(p)};g.append(o)}
     }
     show(1);
     return{refresh:()=>show(p),reset:()=>{p=1;show(1)}}
    }
    function setupTableSearch(x,y){
     let s=document.getElementById(x),t=document.getElementById(y);if(!s||!t)return;
     let z=setupPagination(y,10);
     s.addEventListener('input',function(){
      let q=this.value.toLowerCase().trim(),
       b=t.querySelector('tbody'),r=[...b.querySelectorAll('tr')];let v=0;
      r.forEach(o=>{
       if(o.cells.length==1&&o.cells[0].colSpan)return;
       let f=o.textContent.toLowerCase().includes(q)||q=='';
       o.style.display=f?'':'none';if(f)v++
      });
      let N=b.querySelector('.no-results-row');
      if(!v&&q){
       if(!N){N=document.createElement('tr');N.className='no-results-row';
        N.innerHTML=`<td colspan="100%" style="text-align:center;padding:2rem;color:var(--muted-color);"><i class="fa-solid fa-search" style="font-size:2rem;margin-bottom:1rem;"></i><h3>Arama sonucu bulunamadı</h3><p>"${q}" için sonuç bulunamadı</p></td>`;
        b.append(N)}N.style.display=''
      }else if(N)N.style.display='none';
      let P=t.parentNode.querySelector('.pagination-container');if(P)P.style.display=q==''?'flex':'none';
      if(z&&q=='')z.reset()
     })
    }
    [['groupPermissionSearch','groupPermissionsTable'],
     ['userAssignmentSearch','userAssignmentsTable'],
     ['userGroupSearch','userGroupsTable'],
     ['personnelRoleSearch','personnelRoleAssignmentsTable'],
     ['personnelRoleManagementSearch','personnelRoleManagementTable']
    ].forEach(([a,b])=>setupTableSearch(a,b));
    document.querySelectorAll('form').forEach(f=>{
     f.addEventListener('submit',e=>{
      let R=f.querySelectorAll('[required]'),ok=1;
      R.forEach(r=>{
       if(!r.value.trim()){ok=0;r.style.borderColor='var(--error-color)';r.focus()}
       else r.style.borderColor=''
      });
      if(!ok){e.preventDefault();let M=f.querySelector('.form-error');
       if(!M){M=document.createElement('div');M.className='form-error';
        M.style.cssText='color:var(--error-color);margin-top:.5rem;font-size:.9rem;';
        M.innerHTML='<i class="fa-solid fa-exclamation-triangle"></i> Lütfen tüm gerekli alanları doldurun.';f.append(M)}
       M.style.display='block';setTimeout(()=>M.style.display='none',3e3)}
     })
    });
    document.querySelectorAll('.alert').forEach(A=>{
     setTimeout(()=>{A.style.opacity=0;setTimeout(()=>A.remove(),300)},5e3)
    });
    function setupMobileResponsiveness(){
     document.querySelectorAll('table').forEach(t=>{
      let w=t.closest('.table-container');if(w&&!w.querySelector('.scroll-indicator')){
       let d=document.createElement('div');d.className='scroll-indicator';
       d.innerHTML='<i class="fa-solid fa-arrows-left-right"></i> Kaydırmak için sürükleyin';
       d.style.cssText='display:none;text-align:center;padding:.5rem;background:var(--muted-background-color);color:var(--muted-color);font-size:.8rem;border-radius:.25rem;margin-bottom:.5rem;';
       w.insertBefore(d,t);
       let c=()=>d.style.display=innerWidth<768?'block':'none';c();addEventListener('resize',c)
      }
     });
     document.querySelectorAll('.grid').forEach(g=>{
      if(!g.style.gridTemplateColumns.includes('auto-fit'))g.style.gridTemplateColumns='repeat(auto-fit,minmax(250px,1fr))'
     })
    }
    setupMobileResponsiveness();
    console.log('✅ HR Control Center initialized - All sections visible')
   });
   