@component('core::layouts.organization-admin', ['layoutOrganization' => $organization, 'pageTitle' => 'News'])
@php
    $permissions = $newsPermissions ?? [];
@endphp
<style>
.news-page{max-width:1440px;margin:0 auto;padding:24px 20px 48px;color:var(--ink,#18344a)}
.news-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:24px}
.news-eyebrow{font-size:12px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--brand,#1678b9)}
.news-heading h1{font-size:30px;line-height:1.2;font-weight:750;margin:5px 0}
.news-subtitle{color:var(--muted,#60788a);font-size:14px}
.news-btn{border:1px solid var(--line,#d8e5ed);border-radius:9px;padding:9px 14px;font-size:13px;font-weight:650;background:#fff;color:var(--ink,#18344a);cursor:pointer}
.news-btn.primary{background:var(--brand,#1678b9);border-color:var(--brand,#1678b9);color:white}
.news-btn.danger{color:#a12626;border-color:#efcaca}
.news-btn:disabled{opacity:.45;cursor:not-allowed}
.news-panel{background:var(--panel,#fff);border:1px solid var(--line,#d8e5ed);border-radius:14px;padding:18px;box-shadow:0 2px 8px #18344a0a}
.news-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}
.news-stat{padding:16px 18px;background:var(--panel,#fff);border:1px solid var(--line,#d8e5ed);border-radius:12px}
.news-stat span{font-size:12px;color:var(--muted,#60788a)}.news-stat strong{display:block;font-size:25px;margin-top:5px}
.news-toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px}
.news-toolbar input,.news-toolbar select,.news-field input,.news-field select,.news-field textarea{width:100%;border:1px solid var(--line,#d8e5ed);border-radius:8px;padding:10px 11px;background:white;color:#18344a;font:inherit;font-size:13px}
.news-toolbar .search{flex:1;min-width:220px}.news-toolbar select{width:auto;min-width:145px}
.news-table-wrap{overflow:auto}.news-table{width:100%;border-collapse:collapse;min-width:720px}
.news-table th{text-align:left;color:var(--muted,#60788a);font-size:11px;text-transform:uppercase;letter-spacing:.06em;padding:11px 12px;border-bottom:1px solid var(--line,#d8e5ed)}
.news-table td{padding:14px 12px;border-bottom:1px solid var(--line,#e6edf2);font-size:13px;vertical-align:middle}
.news-title{font-weight:700;color:var(--ink,#18344a)}.news-meta{font-size:11px;color:var(--muted,#60788a);margin-top:4px}
.news-status{display:inline-flex;padding:4px 8px;border-radius:20px;font-size:11px;font-weight:700;text-transform:capitalize;background:#edf2f6;color:#526575}
.news-status.published{background:#e7f5ed;color:#176b45}.news-status.scheduled{background:#fff4df;color:#8b5b0b}.news-status.archived{background:#f1edf5;color:#69527b}
.news-actions{display:flex;gap:6px;flex-wrap:wrap}.news-actions .news-btn{padding:6px 9px;font-size:11px}
.news-empty{text-align:center;padding:48px 15px;color:var(--muted,#60788a)}
.news-empty strong{display:block;color:var(--ink,#18344a);font-size:16px;margin-bottom:6px}
.news-modal{position:fixed;inset:0;background:#10253688;z-index:1000;display:none;align-items:center;justify-content:center;padding:18px}
.news-modal.open{display:flex}.news-dialog{background:white;border-radius:15px;width:min(900px,100%);max-height:92vh;overflow:auto;box-shadow:0 20px 60px #10253644}
.news-dialog-head{display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid #e4ebf0;position:sticky;top:0;background:white;z-index:2}
.news-dialog-head h2{font-size:19px;font-weight:750;color:#18344a}.news-dialog-body{padding:22px}
.news-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.news-field{display:flex;flex-direction:column;gap:6px}.news-field.full{grid-column:1/-1}.news-field label{font-size:12px;font-weight:700;color:#385367}.news-field textarea{min-height:180px;resize:vertical}.news-help{font-size:11px;color:#728595}
.news-form-actions{display:flex;justify-content:space-between;gap:10px;align-items:center;padding-top:18px;margin-top:18px;border-top:1px solid #e4ebf0}
.news-toast{position:fixed;right:22px;bottom:22px;z-index:1100;background:#18344a;color:white;padding:12px 16px;border-radius:9px;box-shadow:0 8px 25px #10253633;display:none;max-width:min(420px,calc(100vw - 44px));font-size:13px}
.news-toast.error{background:#a12626}
@media(max-width:760px){.news-page{padding:18px 12px 35px}.news-heading{flex-direction:column}.news-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.news-form-grid{grid-template-columns:1fr}.news-field.full{grid-column:auto}.news-toolbar select{flex:1}.news-dialog-body{padding:16px}}
</style>

<div class="news-page" id="newsWorkspace"
     data-api="{{ url('/api/v1/manage/news') }}"
     data-timezone="{{ $organization->timezone ?: config('app.timezone') }}"
     data-can-create="{{ !empty($permissions['news.create']) ? '1' : '0' }}"
     data-can-update="{{ !empty($permissions['news.update']) ? '1' : '0' }}"
     data-can-publish="{{ !empty($permissions['news.publish']) ? '1' : '0' }}"
     data-can-schedule="{{ !empty($permissions['news.schedule']) ? '1' : '0' }}"
     data-can-delete="{{ !empty($permissions['news.delete']) ? '1' : '0' }}"
     data-can-archive="{{ !empty($permissions['news.archive']) ? '1' : '0' }}"
     data-can-media="{{ !empty($permissions['news.manage_media']) ? '1' : '0' }}"
     data-can-audiences="{{ !empty($permissions['news.manage_audiences']) ? '1' : '0' }}"
     data-can-pin="{{ !empty($permissions['news.pin']) ? '1' : '0' }}">
    <div class="news-heading">
        <div>
            <div class="news-eyebrow">Organization workspace</div>
            <h1>News</h1>
            <p class="news-subtitle">Create, manage and publish news and restricted announcements.</p>
        </div>
        @if (!empty($permissions['news.create']))
            <button class="news-btn primary" id="createNewsBtn" type="button">＋ Create news</button>
        @endif
    </div>

    <div class="news-stats">
        <div class="news-stat"><span>All articles</span><strong id="statAll">—</strong></div>
        <div class="news-stat"><span>Published</span><strong id="statPublished">—</strong></div>
        <div class="news-stat"><span>Drafts</span><strong id="statDraft">—</strong></div>
        <div class="news-stat"><span>Scheduled</span><strong id="statScheduled">—</strong></div>
    </div>

    <section class="news-panel">
        <div class="news-toolbar">
            <input class="search" id="newsSearch" type="search" placeholder="Search news by title or summary…" aria-label="Search news">
            <select id="newsStatus" aria-label="Filter by status">
                <option value="">All statuses</option><option value="draft">Draft</option><option value="scheduled">Scheduled</option><option value="published">Published</option><option value="archived">Archived</option>
            </select>
            <select id="newsVisibility" aria-label="Filter by visibility">
                <option value="">All visibility</option><option value="public">Public</option><option value="restricted">Restricted</option>
            </select>
            <button class="news-btn" id="refreshNewsBtn" type="button">Refresh</button>
        </div>
        <div class="news-table-wrap">
            <table class="news-table">
                <thead><tr><th>Article</th><th>Status</th><th>Visibility</th><th>Last updated</th><th>Actions</th></tr></thead>
                <tbody id="newsRows"><tr><td colspan="5" class="news-empty">Loading news…</td></tr></tbody>
            </table>
        </div>
        <div id="newsPagination" class="news-toolbar" style="justify-content:space-between;margin:14px 0 0">
            <span class="news-help" id="newsPageInfo"></span><div style="display:flex;gap:8px"><button class="news-btn" id="prevPage" type="button">Previous</button><button class="news-btn" id="nextPage" type="button">Next</button></div>
        </div>
    </section>
</div>

<div class="news-modal" id="newsEditorModal" role="dialog" aria-modal="true" aria-labelledby="newsEditorTitle">
    <div class="news-dialog">
        <div class="news-dialog-head"><h2 id="newsEditorTitle">Create news</h2><button class="news-btn" id="closeNewsEditor" type="button">✕</button></div>
        <form id="newsEditorForm" class="news-dialog-body">
            <input type="hidden" id="newsId">
            <div class="news-form-grid">
                <div class="news-field full"><label for="newsTitle">Title *</label><input id="newsTitle" maxlength="220" required></div>
                <div class="news-field full"><label for="newsSummary">Summary</label><textarea id="newsSummary" maxlength="2000" style="min-height:76px"></textarea></div>
                <div class="news-field"><label for="newsVisibilityInput">Visibility *</label><select id="newsVisibilityInput" required><option value="public">Public</option><option value="restricted">Restricted audience</option></select></div>
                <div class="news-field"><label for="newsCategories">Categories</label><select id="newsCategories" multiple style="min-height:90px"></select><span class="news-help">Hold Ctrl / Cmd to select multiple.</span></div>
                <div class="news-field full" id="newsAudienceFields" style="display:none;border:1px solid #d8e5ed;border-radius:10px;padding:13px">
                    <label>Restricted audience *</label>
                    <div class="news-field"><label for="audienceType">Member audience</label><select id="audienceType"><option value="all_members">All active members</option><option value="unit">A specific unit</option></select></div>
                    <div class="news-field" id="audienceUnitWrap" style="display:none;margin-top:10px"><label for="audienceUnitId">Unit ID</label><input id="audienceUnitId" type="number" min="1" placeholder="Enter unit ID"></div>
                    <span class="news-help">Restricted articles require an audience. Unit IDs are validated against this organization.</span>
                </div>
                <div class="news-field full"><label for="newsContent">Article content (HTML) *</label><textarea id="newsContent" required placeholder="<p>Write your article content here…</p>"></textarea><span class="news-help">Basic HTML is supported. Unsafe markup is removed by the server when saved. Malayalam and other Unicode text are supported.</span></div>
                <div class="news-field"><label for="newsLocation">Publishing location</label><input id="newsLocation" maxlength="180" placeholder="Optional location"></div>
                <div class="news-field"><label for="newsFeaturedImage">Featured image</label><input id="newsFeaturedImage" type="file" accept="image/jpeg,image/png,image/webp"><span class="news-help">JPEG, PNG or WebP; maximum 10 MB. Uploads after saving.</span></div>
            </div>
            <div class="news-form-actions">
                <span class="news-help" id="newsEditorHint">Save as draft. You can publish or schedule it afterwards.</span>
                <div style="display:flex;gap:8px"><button class="news-btn" id="cancelNewsEditor" type="button">Cancel</button><button class="news-btn primary" id="saveNewsBtn" type="submit">Save draft</button></div>
            </div>
        </form>
    </div>
</div>
<div class="news-modal" id="newsScheduleModal" role="dialog" aria-modal="true" aria-labelledby="scheduleTitle">
    <div class="news-dialog" style="max-width:480px">
        <div class="news-dialog-head"><h2 id="scheduleTitle">Schedule publication</h2><button class="news-btn" id="closeSchedule" type="button">✕</button></div>
        <form id="scheduleForm" class="news-dialog-body">
            <input type="hidden" id="scheduleNewsId">
            <div class="news-field"><label for="scheduleAt">Publish at ({{ $organization->timezone ?: config('app.timezone') }})</label><input id="scheduleAt" type="datetime-local" required><span class="news-help">The time is interpreted in your organization's timezone.</span></div>
            <div class="news-form-actions"><span></span><div style="display:flex;gap:8px"><button class="news-btn" type="button" id="cancelSchedule">Cancel</button><button class="news-btn primary" type="submit">Schedule</button></div></div>
        </form>
    </div>
</div>
<div class="news-toast" id="newsToast" role="status"></div>

<script>
(() => {
    const root = document.getElementById('newsWorkspace');
    if (!root) return;
    const api = root.dataset.api;
    const timezone = root.dataset.timezone;
    const can = key => root.dataset['can' + key] === '1';
    const $ = id => document.getElementById(id);
    let page = 1, lastPage = 1, rows = [], categories = [];
    const headers = {'Accept':'application/json','Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'};
    const toast = (message, error=false) => {
        const el=$('newsToast'); el.textContent=message; el.classList.toggle('error',error); el.style.display='block';
        clearTimeout(toast.timer); toast.timer=setTimeout(()=>el.style.display='none',4200);
    };
    async function request(url, options={}) {
        const response=await fetch(url,{credentials:'same-origin',...options,headers:{...headers,...(options.headers||{})}});
        if(response.status===204) return null;
        const data=await response.json().catch(()=>({message:'Unexpected server response.'}));
        if(!response.ok) {
            const detail=data.errors ? Object.values(data.errors).flat().join(' ') : data.message;
            throw new Error(detail || `Request failed (${response.status}).`);
        }
        return data;
    }
    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
    const date = value => value ? new Intl.DateTimeFormat(undefined,{dateStyle:'medium',timeStyle:'short',timeZone:timezone}).format(new Date(value)) : '—';
    const showModal = id => $(id).classList.add('open');
    const hideModal = id => $(id).classList.remove('open');
    function actionButton(label, action, id, extra='') {
        return `<button type="button" class="news-btn ${extra}" data-action="${action}" data-id="${id}">${label}</button>`;
    }
    function render() {
        const body=$('newsRows');
        if(!rows.length){body.innerHTML='<tr><td colspan="5" class="news-empty"><strong>No news articles found</strong>Create your first article or change the filters.</td></tr>';return;}
        body.innerHTML=rows.map(item=>{
            const status=item.status?.value || item.status || 'draft';
            let actions='';
            if(can('Update')) actions+=actionButton('Edit','edit',item.id);
            if(status==='draft'||status==='scheduled'){
                if(status==='draft'&&can('Publish')) actions+=actionButton('Publish','publish',item.id,'primary');
                if(can('Schedule')) actions+=status==='scheduled'?actionButton('Cancel schedule','unschedule',item.id):actionButton('Schedule','schedule',item.id);
            }
            if(status==='published'&&can('Pin')) actions+=actionButton(item.is_pinned?'Unpin':'Pin', 'pin',item.id);
            if(status!=='archived'&&can('Archive')) actions+=actionButton('Archive','archive',item.id);
            if(status==='archived'&&can('Archive')) actions+=actionButton('Restore','restore',item.id);
            if(can('Delete')) actions+=actionButton('Delete','delete',item.id,'danger');
            return `<tr>
                <td><div class="news-title">${escapeHtml(item.title)}</div><div class="news-meta">${escapeHtml(item.summary||'No summary')} · #${item.id}</div></td>
                <td><span class="news-status ${escapeHtml(status)}">${escapeHtml(status)}</span>${item.scheduled_at?`<div class="news-meta">${date(item.scheduled_at)}</div>`:''}</td>
                <td>${escapeHtml(item.visibility?.value||item.visibility||'public')}</td>
                <td>${date(item.updated_at||item.created_at)}</td>
                <td><div class="news-actions">${actions||'<span class="news-help">No actions available</span>'}</div></td>
            </tr>`;
        }).join('');
    }
    async function load() {
        $('newsRows').innerHTML='<tr><td colspan="5" class="news-empty">Loading news…</td></tr>';
        const params=new URLSearchParams({page:String(page)});
        if($('newsSearch').value.trim())params.set('search',$('newsSearch').value.trim());
        if($('newsStatus').value)params.set('status',$('newsStatus').value);
        if($('newsVisibility').value)params.set('visibility',$('newsVisibility').value);
        try{
            const result=await request(`${api}?${params}`);
            rows=result.data||[];lastPage=result.last_page||1;render();
            $('newsPageInfo').textContent=`Page ${result.current_page||1} of ${lastPage} · ${result.total||0} articles`;
            $('prevPage').disabled=page<=1;$('nextPage').disabled=page>=lastPage;
            // Stats reflect the currently loaded organization-wide counts when all records fit one page.
            if(!params.has('status')&&!params.has('visibility')&&!params.has('search')){
                $('statAll').textContent=result.total??rows.length;
                $('statPublished').textContent=rows.filter(x=>(x.status?.value||x.status)==='published').length+(result.total>rows.length?' +':'');
                $('statDraft').textContent=rows.filter(x=>(x.status?.value||x.status)==='draft').length+(result.total>rows.length?' +':'');
                $('statScheduled').textContent=rows.filter(x=>(x.status?.value||x.status)==='scheduled').length+(result.total>rows.length?' +':'');
            }
        }catch(error){$('newsRows').innerHTML=`<tr><td colspan="5" class="news-empty">${escapeHtml(error.message)}</td></tr>`;toast(error.message,true);}
    }
    async function loadCategories() {
        if(!can('Update')&&!can('Create'))return;
        try{categories=await request(`${api}/categories`);$('newsCategories').innerHTML=categories.filter(c=>c.is_active).map(c=>`<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');}
        catch(e){/* Category permission may be unavailable to this role. */}
    }
    function resetForm(item=null) {
        $('newsEditorForm').reset();$('newsId').value=item?.id||'';
        $('newsTitle').value=item?.title||'';$('newsSummary').value=item?.summary||'';
        $('newsContent').value=item?.content_html||'';$('newsLocation').value=item?.publishing_location||'';
        $('newsVisibilityInput').value=item?.visibility?.value||item?.visibility||'public';
        [...$('newsCategories').options].forEach(o=>o.selected=(item?.categories||[]).some(c=>Number(c.id)===Number(o.value)));
        $('newsAudienceFields').style.display=$('newsVisibilityInput').value==='restricted'&&can('Audiences')?'block':'none';
        $('audienceUnitWrap').style.display=$('audienceType').value==='unit'?'flex':'none';
        $('newsEditorTitle').textContent=item?'Edit news':'Create news';
        $('newsEditorHint').textContent=item?`Editing article #${item.id}`:'Save as draft. You can publish or schedule it afterwards.';
        $('saveNewsBtn').textContent=item?'Save changes':'Save draft';
    }
    async function edit(id) {
        try{const item=await request(`${api}/${id}`);resetForm(item);showModal('newsEditorModal');}
        catch(e){toast(e.message,true);}
    }
    $('createNewsBtn')?.addEventListener('click',()=>{resetForm();showModal('newsEditorModal');});
    ['closeNewsEditor','cancelNewsEditor'].forEach(id=>$(id).addEventListener('click',()=>hideModal('newsEditorModal')));
    $('newsEditorModal').addEventListener('click',e=>{if(e.target===$('newsEditorModal'))hideModal('newsEditorModal');});
    $('newsVisibilityInput').addEventListener('change',()=>{$('newsAudienceFields').style.display=$('newsVisibilityInput').value==='restricted'&&can('Audiences')?'block':'none';});
    $('audienceType').addEventListener('change',()=>{$('audienceUnitWrap').style.display=$('audienceType').value==='unit'?'flex':'none';});
    $('newsEditorForm').addEventListener('submit',async e=>{
        e.preventDefault();
        const id=$('newsId').value;
        const payload={title:$('newsTitle').value.trim(),summary:$('newsSummary').value,content_html:$('newsContent').value,
            publishing_location:$('newsLocation').value,visibility:$('newsVisibilityInput').value,
            category_ids:[...$('newsCategories').selectedOptions].map(o=>Number(o.value))};
        const button=$('saveNewsBtn');button.disabled=true;
        try{
            const saved=await request(id?`${api}/${id}`:api,{method:id?'PUT':'POST',body:JSON.stringify(payload)});
            const news=saved.news||saved;
            if(payload.visibility==='restricted'&&can('Audiences')){
                const type=$('audienceType').value;
                const target={provider:'member',type};
                if(type==='unit')target.id=Number($('audienceUnitId').value);
                await request(`${api}/${news.id}/audiences`,{method:'PUT',body:JSON.stringify({audiences:[target]})});
            }
            const image=$('newsFeaturedImage').files[0];
            if(image&&can('Media')){
                const form=new FormData();form.append('image',image);
                const response=await fetch(`${api}/${news.id}/media/featured`,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:form});
                const data=await response.json().catch(()=>({}));
                if(!response.ok)throw new Error(data.message||'Article saved, but featured image upload failed.');
            }
            hideModal('newsEditorModal');toast(id?'News article updated.':'News article saved as draft.');page=1;await load();
        }catch(error){toast(error.message,true);}finally{button.disabled=false;}
    });
    $('newsRows').addEventListener('click',async e=>{
        const button=e.target.closest('[data-action]');if(!button)return;
        const {action,id}=button.dataset;
        try{
            if(action==='edit'){await edit(id);return;}
            if(action==='schedule'){$('scheduleNewsId').value=id;$('scheduleAt').value='';showModal('newsScheduleModal');return;}
            if(action==='delete'&&!confirm('Permanently delete this news article?'))return;
            if(action==='archive'&&!confirm('Archive this article?'))return;
            if(action==='publish'&&!confirm('Publish this article now?'))return;
            let result;
            if(action==='publish')result=await request(`${api}/${id}/publish`,{method:'POST'});
            if(action==='unschedule')result=await request(`${api}/${id}/schedule`,{method:'DELETE'});
            if(action==='archive')result=await request(`${api}/${id}/archive`,{method:'POST'});
            if(action==='restore')result=await request(`${api}/${id}/restore`,{method:'POST'});
            if(action==='delete')result=await request(`${api}/${id}`,{method:'DELETE'});
            if(action==='pin'){
                const item=rows.find(x=>String(x.id)===id);result=await request(`${api}/${id}/pin`,{method:'PATCH',body:JSON.stringify({is_pinned:!item.is_pinned})});
            }
            toast('News updated successfully.');await load();
        }catch(error){toast(error.message,true);}
    });
    ['closeSchedule','cancelSchedule'].forEach(id=>$(id).addEventListener('click',()=>hideModal('newsScheduleModal')));
    $('scheduleForm').addEventListener('submit',async e=>{
        e.preventDefault();const id=$('scheduleNewsId').value,scheduled_at=$('scheduleAt').value;
        try{await request(`${api}/${id}/schedule`,{method:'POST',body:JSON.stringify({scheduled_at})});hideModal('newsScheduleModal');toast('Publication scheduled.');await load();}
        catch(error){toast(error.message,true);}
    });
    $('refreshNewsBtn').addEventListener('click',()=>load());
    $('newsStatus').addEventListener('change',()=>{page=1;load();});
    $('newsVisibility').addEventListener('change',()=>{page=1;load();});
    let searchTimer; $('newsSearch').addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(()=>{page=1;load();},350);});
    $('prevPage').addEventListener('click',()=>{if(page>1){page--;load();}});
    $('nextPage').addEventListener('click',()=>{if(page<lastPage){page++;load();}});
    loadCategories();load();
})();
</script>
@endcomponent
