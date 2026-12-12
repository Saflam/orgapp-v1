@component('core::layouts.organization-admin', ['layoutOrganization' => $organization, 'pageTitle' => 'Articles'])
@php
    $permissions = $articlePermissions ?? [];
@endphp
<style>
.article-page{max-width:1440px;margin:0 auto;padding:24px 20px 48px;color:var(--ink,#18344a)}
.article-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:24px}
.article-eyebrow{font-size:12px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--brand,#1678b9)}
.article-heading h1{font-size:30px;line-height:1.2;font-weight:750;margin:5px 0}
.article-subtitle{color:var(--muted,#60788a);font-size:14px}
.article-btn{border:1px solid var(--line,#d8e5ed);border-radius:9px;padding:9px 14px;font-size:13px;font-weight:650;background:#fff;color:var(--ink,#18344a);cursor:pointer}
.article-btn.primary{background:var(--brand,#1678b9);border-color:var(--brand,#1678b9);color:white}
.article-btn.danger{color:#a12626;border-color:#efcaca}
.article-btn:disabled{opacity:.45;cursor:not-allowed}
.article-panel{background:var(--panel,#fff);border:1px solid var(--line,#d8e5ed);border-radius:14px;padding:18px;box-shadow:0 2px 8px #18344a0a}
.article-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}
.article-stat{padding:16px 18px;background:var(--panel,#fff);border:1px solid var(--line,#d8e5ed);border-radius:12px}
.article-stat span{font-size:12px;color:var(--muted,#60788a)}.article-stat strong{display:block;font-size:25px;margin-top:5px}
.article-toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px}
.article-toolbar input,.article-toolbar select,.article-field input,.article-field select,.article-field textarea{width:100%;border:1px solid var(--line,#d8e5ed);border-radius:8px;padding:10px 11px;background:white;color:#18344a;font:inherit;font-size:13px}
.article-toolbar .search{flex:1;min-width:220px}.article-toolbar select{width:auto;min-width:145px}
.article-table-wrap{overflow:auto}.article-table{width:100%;border-collapse:collapse;min-width:720px}
.article-table th{text-align:left;color:var(--muted,#60788a);font-size:11px;text-transform:uppercase;letter-spacing:.06em;padding:11px 12px;border-bottom:1px solid var(--line,#d8e5ed)}
.article-table td{padding:14px 12px;border-bottom:1px solid var(--line,#e6edf2);font-size:13px;vertical-align:middle}
.article-title{font-weight:700;color:var(--ink,#18344a)}.article-meta{font-size:11px;color:var(--muted,#60788a);margin-top:4px}
.article-status{display:inline-flex;padding:4px 8px;border-radius:20px;font-size:11px;font-weight:700;text-transform:capitalize;background:#edf2f6;color:#526575}
.article-status.published{background:#e7f5ed;color:#176b45}.article-status.scheduled{background:#fff4df;color:#8b5b0b}.article-status.archived{background:#f1edf5;color:#69527b}
.article-actions{display:flex;gap:6px;flex-wrap:wrap}.article-actions .article-btn{padding:6px 9px;font-size:11px}
.article-empty{text-align:center;padding:48px 15px;color:var(--muted,#60788a)}
.article-empty strong{display:block;color:var(--ink,#18344a);font-size:16px;margin-bottom:6px}
.article-modal{position:fixed;inset:0;background:#10253688;z-index:1000;display:none;align-items:center;justify-content:center;padding:18px}
.article-modal.open{display:flex}.article-dialog{background:white;border-radius:15px;width:min(900px,100%);max-height:92vh;overflow:auto;box-shadow:0 20px 60px #10253644}
.article-dialog-head{display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid #e4ebf0;position:sticky;top:0;background:white;z-index:2}
.article-dialog-head h2{font-size:19px;font-weight:750;color:#18344a}.article-dialog-body{padding:22px}
.article-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.article-field{display:flex;flex-direction:column;gap:6px}.article-field.full{grid-column:1/-1}.article-field label{font-size:12px;font-weight:700;color:#385367}.article-field textarea{min-height:180px;resize:vertical}.article-rich-toolbar{display:flex;gap:6px;flex-wrap:wrap;padding:8px;border:1px solid var(--line,#d8e5ed);border-bottom:0;border-radius:8px 8px 0 0;background:#f6f9fb}.article-rich-toolbar button{border:1px solid #d8e5ed;border-radius:6px;background:#fff;padding:5px 9px;font-size:12px;cursor:pointer}.article-rich-editor{min-height:240px;max-height:520px;overflow:auto;border:1px solid var(--line,#d8e5ed);border-radius:0 0 8px 8px;padding:12px;background:#fff;color:#18344a;font:inherit;font-size:14px;line-height:1.6;outline:none}.article-rich-editor:focus{border-color:var(--brand,#1678b9);box-shadow:0 0 0 2px #1678b922}.article-rich-editor:empty:before{content:attr(data-placeholder);color:#91a0aa}.article-help{font-size:11px;color:#728595}
.article-form-actions{display:flex;justify-content:space-between;gap:10px;align-items:center;padding-top:18px;margin-top:18px;border-top:1px solid #e4ebf0}
.article-toast{position:fixed;right:22px;bottom:22px;z-index:1100;background:#18344a;color:white;padding:12px 16px;border-radius:9px;box-shadow:0 8px 25px #10253633;display:none;max-width:min(420px,calc(100vw - 44px));font-size:13px}
.article-toast.error{background:#a12626}
@media(max-width:760px){.article-page{padding:18px 12px 35px}.article-heading{flex-direction:column}.article-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.article-form-grid{grid-template-columns:1fr}.article-field.full{grid-column:auto}.article-toolbar select{flex:1}.article-dialog-body{padding:16px}}
</style>

<div class="article-page" id="articleWorkspace"
     data-api="{{ url('/api/v1/manage/articles') }}"
     data-timezone="{{ $organization->timezone ?: config('app.timezone') }}"
     data-can-create="{{ !empty($permissions['articles.create']) ? '1' : '0' }}"
     data-can-update="{{ !empty($permissions['articles.update']) ? '1' : '0' }}"
     data-can-publish="{{ !empty($permissions['articles.publish']) ? '1' : '0' }}"
     data-can-schedule="{{ !empty($permissions['articles.schedule']) ? '1' : '0' }}"
     data-can-delete="{{ !empty($permissions['articles.delete']) ? '1' : '0' }}"
     data-can-archive="{{ !empty($permissions['articles.archive']) ? '1' : '0' }}"
     data-can-media="{{ !empty($permissions['articles.manage_media']) ? '1' : '0' }}"
     data-can-audiences="{{ !empty($permissions['articles.manage_audiences']) ? '1' : '0' }}"
     data-can-pin="{{ !empty($permissions['articles.pin']) ? '1' : '0' }}">
    <div class="article-heading">
        <div>
            <div class="article-eyebrow">Organization workspace</div>
            <h1>Article</h1>
            <p class="article-subtitle">Create, manage and publish article and restricted announcements.</p>
        </div>
        @if (!empty($permissions['articles.create']))
            <button class="article-btn primary" id="createArticleBtn" type="button">＋ Create article</button>
        @endif
    </div>

    <div class="article-stats">
        <div class="article-stat"><span>All articles</span><strong id="statAll">—</strong></div>
        <div class="article-stat"><span>Published</span><strong id="statPublished">—</strong></div>
        <div class="article-stat"><span>Drafts</span><strong id="statDraft">—</strong></div>
        <div class="article-stat"><span>Scheduled</span><strong id="statScheduled">—</strong></div>
    </div>

    <section class="article-panel">
        <div class="article-toolbar">
            <input class="search" id="articleSearch" type="search" placeholder="Search by title (English or Malayalam)…" aria-label="Search article">
            <select id="articleStatus" aria-label="Filter by status">
                <option value="">All statuses</option><option value="draft">Draft</option><option value="scheduled">Scheduled</option><option value="published">Published</option><option value="archived">Archived</option>
            </select>
            <select id="articleVisibility" aria-label="Filter by visibility">
                <option value="">All visibility</option><option value="public">Public</option><option value="restricted">Restricted</option>
            </select>
            <button class="article-btn" id="refreshArticleBtn" type="button">Refresh</button>
        </div>
        <div class="article-table-wrap">
            <table class="article-table">
                <thead><tr><th>Article</th><th>Status</th><th>Visibility</th><th>Last updated</th><th>Actions</th></tr></thead>
                <tbody id="articleRows"><tr><td colspan="5" class="article-empty">Loading articles…</td></tr></tbody>
            </table>
        </div>
        <div id="articlePagination" class="article-toolbar" style="justify-content:space-between;margin:14px 0 0">
            <span class="article-help" id="articlePageInfo"></span><div style="display:flex;gap:8px"><button class="article-btn" id="prevPage" type="button">Previous</button><button class="article-btn" id="nextPage" type="button">Next</button></div>
        </div>
    </section>
</div>

<div class="article-modal" id="articleEditorModal" role="dialog" aria-modal="true" aria-labelledby="articleEditorTitle">
    <div class="article-dialog">
        <div class="article-dialog-head"><h2 id="articleEditorTitle">Create article</h2><button class="article-btn" id="closeArticleEditor" type="button">✕</button></div>
        <form id="articleEditorForm" class="article-dialog-body">
            <input type="hidden" id="articleId">
            <div class="article-form-grid">
                <div class="article-field full"><label for="articleTitle">Title *</label><input id="articleTitle" maxlength="220" required></div>
                <div class="article-field full"><label for="articleTitleEnglish">Title English (for search) *</label><input id="articleTitleEnglish" maxlength="220" required></div>
                <div class="article-field"><label for="articleVisibilityInput">Visibility *</label><select id="articleVisibilityInput" required><option value="public">Public</option><option value="restricted">Restricted audience</option></select></div>
                <div class="article-field"><label for="articleCategories">Categories</label><select id="articleCategories" multiple style="min-height:90px"></select><span class="article-help">Hold Ctrl / Cmd to select multiple.</span></div>
                <div class="article-field full" id="articleAudienceFields" style="display:none;border:1px solid #d8e5ed;border-radius:10px;padding:13px">
                    <label>Restricted audience *</label>
                    <div class="article-field"><label for="audienceType">Member audience</label><select id="audienceType"><option value="all_members">All active members</option><option value="unit">A specific unit</option></select></div>
                    <div class="article-field" id="audienceUnitWrap" style="display:none;margin-top:10px"><label for="audienceUnitId">Unit ID</label><input id="audienceUnitId" type="number" min="1" placeholder="Enter unit ID"></div>
                    <span class="article-help">Restricted articles require an audience. Unit IDs are validated against this organization.</span>
                </div>
                <div class="article-field full"><label for="articleContent">Content *</label><div class="article-rich-toolbar" role="toolbar" aria-label="Article formatting"><button type="button" data-command="bold"><strong>B</strong></button><button type="button" data-command="italic"><em>I</em></button><button type="button" data-command="underline"><u>U</u></button><button type="button" data-command="insertUnorderedList">Bullets</button><button type="button" data-command="insertOrderedList">Numbered list</button><button type="button" data-command="formatBlock" data-value="h2">Heading</button><button type="button" data-command="formatBlock" data-value="p">Paragraph</button></div><div id="articleContent" class="article-rich-editor" contenteditable="true" role="textbox" aria-multiline="true" data-placeholder="Write your article content here…"></div><span class="article-help">Rich-text HTML editor. Unsafe markup is removed by the server when saved. Malayalam and other Unicode text are supported.</span></div>
                <div class="article-field"><label for="articleFeaturedImage">Featured image</label><input id="articleFeaturedImage" type="file" accept="image/jpeg,image/png,image/webp"><span class="article-help">JPEG, PNG or WebP; maximum 10 MB. Uploads after saving.</span></div>
            </div>
            <div class="article-form-actions">
                <span class="article-help" id="articleEditorHint">Save as draft. You can publish or schedule it afterwards.</span>
                <div style="display:flex;gap:8px"><button class="article-btn" id="cancelArticleEditor" type="button">Cancel</button><button class="article-btn primary" id="saveArticleBtn" type="submit">Save draft</button></div>
            </div>
        </form>
    </div>
</div>
<div class="article-modal" id="articleScheduleModal" role="dialog" aria-modal="true" aria-labelledby="scheduleTitle">
    <div class="article-dialog" style="max-width:480px">
        <div class="article-dialog-head"><h2 id="scheduleTitle">Schedule publication</h2><button class="article-btn" id="closeSchedule" type="button">✕</button></div>
        <form id="scheduleForm" class="article-dialog-body">
            <input type="hidden" id="scheduleArticleId">
            <div class="article-field"><label for="scheduleAt">Publish at ({{ $organization->timezone ?: config('app.timezone') }})</label><input id="scheduleAt" type="datetime-local" required><span class="article-help">The time is interpreted in your organization's timezone.</span></div>
            <div class="article-form-actions"><span></span><div style="display:flex;gap:8px"><button class="article-btn" type="button" id="cancelSchedule">Cancel</button><button class="article-btn primary" type="submit">Schedule</button></div></div>
        </form>
    </div>
</div>
<div class="article-toast" id="articleToast" role="status"></div>

<script>
(() => {
    const root = document.getElementById('articleWorkspace');
    if (!root) return;
    const api = root.dataset.api;
    const timezone = root.dataset.timezone;
    const can = key => root.dataset['can' + key] === '1';
    const $ = id => document.getElementById(id);
    let page = 1, lastPage = 1, rows = [], categories = [];
    const headers = {'Accept':'application/json','Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'};
    const toast = (message, error=false) => {
        const el=$('articleToast'); el.textContent=message; el.classList.toggle('error',error); el.style.display='block';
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
        return `<button type="button" class="article-btn ${extra}" data-action="${action}" data-id="${id}">${label}</button>`;
    }
    function render() {
        const body=$('articleRows');
        if(!rows.length){body.innerHTML='<tr><td colspan="5" class="article-empty"><strong>No articles found</strong>Create your first article or change the filters.</td></tr>';return;}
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
                <td><div class="article-title">${escapeHtml(item.title)}</div><div class="article-meta">${escapeHtml(item.title_english||'')} · #${item.id}</div></td>
                <td><span class="article-status ${escapeHtml(status)}">${escapeHtml(status)}</span>${item.scheduled_at?`<div class="article-meta">${date(item.scheduled_at)}</div>`:''}</td>
                <td>${escapeHtml(item.visibility?.value||item.visibility||'public')}</td>
                <td>${date(item.updated_at||item.created_at)}</td>
                <td><div class="article-actions">${actions||'<span class="article-help">No actions available</span>'}</div></td>
            </tr>`;
        }).join('');
    }
    async function load() {
        $('articleRows').innerHTML='<tr><td colspan="5" class="article-empty">Loading articles…</td></tr>';
        const params=new URLSearchParams({page:String(page)});
        if($('articleSearch').value.trim())params.set('search',$('articleSearch').value.trim());
        if($('articleStatus').value)params.set('status',$('articleStatus').value);
        if($('articleVisibility').value)params.set('visibility',$('articleVisibility').value);
        try{
            const result=await request(`${api}?${params}`);
            rows=result.data||[];lastPage=result.last_page||1;render();
            $('articlePageInfo').textContent=`Page ${result.current_page||1} of ${lastPage} · ${result.total||0} articles`;
            $('prevPage').disabled=page<=1;$('nextPage').disabled=page>=lastPage;
            // Stats reflect the currently loaded organization-wide counts when all records fit one page.
            if(!params.has('status')&&!params.has('visibility')&&!params.has('search')){
                $('statAll').textContent=result.total??rows.length;
                $('statPublished').textContent=rows.filter(x=>(x.status?.value||x.status)==='published').length+(result.total>rows.length?' +':'');
                $('statDraft').textContent=rows.filter(x=>(x.status?.value||x.status)==='draft').length+(result.total>rows.length?' +':'');
                $('statScheduled').textContent=rows.filter(x=>(x.status?.value||x.status)==='scheduled').length+(result.total>rows.length?' +':'');
            }
        }catch(error){$('articleRows').innerHTML=`<tr><td colspan="5" class="article-empty">${escapeHtml(error.message)}</td></tr>`;toast(error.message,true);}
    }
    async function loadCategories() {
        if(!can('Update')&&!can('Create'))return;
        try{categories=await request(`${api}/categories`);$('articleCategories').innerHTML=categories.filter(c=>c.is_active).map(c=>`<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');}
        catch(e){/* Category permission may be unavailable to this role. */}
    }
    function resetForm(item=null) {
        $('articleEditorForm').reset();$('articleId').value=item?.id||'';
        $('articleTitle').value=item?.title||'';$('articleTitleEnglish').value=item?.title_english||'';
        $('articleContent').innerHTML=item?.content_html||'';
        $('articleVisibilityInput').value=item?.visibility?.value||item?.visibility||'public';
        [...$('articleCategories').options].forEach(o=>o.selected=(item?.categories||[]).some(c=>Number(c.id)===Number(o.value)));
        $('articleAudienceFields').style.display=$('articleVisibilityInput').value==='restricted'&&can('Audiences')?'block':'none';
        $('audienceUnitWrap').style.display=$('audienceType').value==='unit'?'flex':'none';
        $('articleEditorTitle').textContent=item?'Edit article':'Create article';
        $('articleEditorHint').textContent=item?`Editing article #${item.id}`:'Save as draft. You can publish or schedule it afterwards.';
        $('saveArticleBtn').textContent=item?'Save changes':'Save draft';
    }
    async function edit(id) {
        try{const item=await request(`${api}/${id}`);resetForm(item);showModal('articleEditorModal');}
        catch(e){toast(e.message,true);}
    }
    $('createArticleBtn')?.addEventListener('click',()=>{resetForm();showModal('articleEditorModal');});
    ['closeArticleEditor','cancelArticleEditor'].forEach(id=>$(id).addEventListener('click',()=>hideModal('articleEditorModal')));
    $('articleEditorModal').addEventListener('click',e=>{if(e.target===$('articleEditorModal'))hideModal('articleEditorModal');});
    $('articleVisibilityInput').addEventListener('change',()=>{$('articleAudienceFields').style.display=$('articleVisibilityInput').value==='restricted'&&can('Audiences')?'block':'none';});
    $('audienceType').addEventListener('change',()=>{$('audienceUnitWrap').style.display=$('audienceType').value==='unit'?'flex':'none';});
    document.querySelectorAll('.article-rich-toolbar [data-command]').forEach(button=>button.addEventListener('click',()=>{
        $('articleContent').focus();
        document.execCommand(button.dataset.command,false,button.dataset.value||null);
    }));
    $('articleEditorForm').addEventListener('submit',async e=>{
        e.preventDefault();
        const id=$('articleId').value;
        const payload={title:$('articleTitle').value.trim(),title_english:$('articleTitleEnglish').value.trim(),content_html:$('articleContent').innerHTML,
            visibility:$('articleVisibilityInput').value,
            category_ids:[...$('articleCategories').selectedOptions].map(o=>Number(o.value))};
        if(!$('articleContent').innerText.trim()){toast('Article content is required.',true);return;}
        const button=$('saveArticleBtn');button.disabled=true;
        try{
            const saved=await request(id?`${api}/${id}`:api,{method:id?'PUT':'POST',body:JSON.stringify(payload)});
            const article=saved.article||saved;
            if(payload.visibility==='restricted'&&can('Audiences')){
                const type=$('audienceType').value;
                const target={provider:'member',type};
                if(type==='unit')target.id=Number($('audienceUnitId').value);
                await request(`${api}/${article.id}/audiences`,{method:'PUT',body:JSON.stringify({audiences:[target]})});
            }
            const image=$('articleFeaturedImage').files[0];
            if(image&&can('Media')){
                const form=new FormData();form.append('image',image);
                const response=await fetch(`${api}/${article.id}/media/featured`,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:form});
                const data=await response.json().catch(()=>({}));
                if(!response.ok)throw new Error(data.message||'Article saved, but featured image upload failed.');
            }
            hideModal('articleEditorModal');toast(id?'Article updated.':'Article saved as draft.');page=1;await load();
        }catch(error){toast(error.message,true);}finally{button.disabled=false;}
    });
    $('articleRows').addEventListener('click',async e=>{
        const button=e.target.closest('[data-action]');if(!button)return;
        const {action,id}=button.dataset;
        try{
            if(action==='edit'){await edit(id);return;}
            if(action==='schedule'){$('scheduleArticleId').value=id;$('scheduleAt').value='';showModal('articleScheduleModal');return;}
            if(action==='delete'&&!confirm('Permanently delete this article?'))return;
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
            toast('Article updated successfully.');await load();
        }catch(error){toast(error.message,true);}
    });
    ['closeSchedule','cancelSchedule'].forEach(id=>$(id).addEventListener('click',()=>hideModal('articleScheduleModal')));
    $('scheduleForm').addEventListener('submit',async e=>{
        e.preventDefault();const id=$('scheduleArticleId').value,scheduled_at=$('scheduleAt').value;
        try{await request(`${api}/${id}/schedule`,{method:'POST',body:JSON.stringify({scheduled_at})});hideModal('articleScheduleModal');toast('Publication scheduled.');await load();}
        catch(error){toast(error.message,true);}
    });
    $('refreshArticleBtn').addEventListener('click',()=>load());
    $('articleStatus').addEventListener('change',()=>{page=1;load();});
    $('articleVisibility').addEventListener('change',()=>{page=1;load();});
    let searchTimer; $('articleSearch').addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(()=>{page=1;load();},350);});
    $('prevPage').addEventListener('click',()=>{if(page>1){page--;load();}});
    $('nextPage').addEventListener('click',()=>{if(page<lastPage){page++;load();}});
    loadCategories();load();
})();
</script>
@endcomponent
