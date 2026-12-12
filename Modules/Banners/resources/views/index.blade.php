@component('core::layouts.organization-admin', ['layoutOrganization' => $organization, 'pageTitle' => 'Banners'])
@php
    $permissions = $bannerPermissions ?? [];
@endphp
<style>
.banner-page{max-width:1440px;margin:0 auto;padding:24px 20px 48px;color:var(--ink,#18344a)}
.banner-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:24px}
.banner-eyebrow{font-size:12px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--brand,#1678b9)}
.banner-heading h1{font-size:30px;line-height:1.2;font-weight:750;margin:5px 0}
.banner-subtitle{color:var(--muted,#60788a);font-size:14px}
.banner-btn{border:1px solid var(--line,#d8e5ed);border-radius:9px;padding:9px 14px;font-size:13px;font-weight:650;background:#fff;color:var(--ink,#18344a);cursor:pointer}
.banner-btn.primary{background:var(--brand,#1678b9);border-color:var(--brand,#1678b9);color:white}
.banner-btn.danger{color:#a12626;border-color:#efcaca}
.banner-btn:disabled{opacity:.45;cursor:not-allowed}
.banner-panel{background:var(--panel,#fff);border:1px solid var(--line,#d8e5ed);border-radius:14px;padding:18px;box-shadow:0 2px 8px #18344a0a}
.banner-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}
.banner-stat{padding:16px 18px;background:var(--panel,#fff);border:1px solid var(--line,#d8e5ed);border-radius:12px}
.banner-stat span{font-size:12px;color:var(--muted,#60788a)}.banner-stat strong{display:block;font-size:25px;margin-top:5px}
.banner-toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px}
.banner-toolbar input,.banner-toolbar select,.banner-field input,.banner-field select,.banner-field textarea{width:100%;border:1px solid var(--line,#d8e5ed);border-radius:8px;padding:10px 11px;background:white;color:#18344a;font:inherit;font-size:13px}
.banner-toolbar .search{flex:1;min-width:220px}.banner-toolbar select{width:auto;min-width:145px}
.banner-table-wrap{overflow:auto}.banner-table{width:100%;border-collapse:collapse;min-width:720px}
.banner-table th{text-align:left;color:var(--muted,#60788a);font-size:11px;text-transform:uppercase;letter-spacing:.06em;padding:11px 12px;border-bottom:1px solid var(--line,#d8e5ed)}
.banner-table td{padding:14px 12px;border-bottom:1px solid var(--line,#e6edf2);font-size:13px;vertical-align:middle}
.banner-title{font-weight:700;color:var(--ink,#18344a)}.banner-meta{font-size:11px;color:var(--muted,#60788a);margin-top:4px}
.banner-status{display:inline-flex;padding:4px 8px;border-radius:20px;font-size:11px;font-weight:700;text-transform:capitalize;background:#edf2f6;color:#526575}
.banner-status.published{background:#e7f5ed;color:#176b45}.banner-status.scheduled{background:#fff4df;color:#8b5b0b}.banner-status.archived{background:#f1edf5;color:#69527b}
.banner-actions{display:flex;gap:6px;flex-wrap:wrap}.banner-actions .banner-btn{padding:6px 9px;font-size:11px}
.banner-empty{text-align:center;padding:48px 15px;color:var(--muted,#60788a)}
.banner-empty strong{display:block;color:var(--ink,#18344a);font-size:16px;margin-bottom:6px}
.banner-modal{position:fixed;inset:0;background:#10253688;z-index:1000;display:none;align-items:center;justify-content:center;padding:18px}
.banner-modal.open{display:flex}.banner-dialog{background:white;border-radius:15px;width:min(900px,100%);max-height:92vh;overflow:auto;box-shadow:0 20px 60px #10253644}
.banner-dialog-head{display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid #e4ebf0;position:sticky;top:0;background:white;z-index:2}
.banner-dialog-head h2{font-size:19px;font-weight:750;color:#18344a}.banner-dialog-body{padding:22px}
.banner-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.banner-field{display:flex;flex-direction:column;gap:6px}.banner-field.full{grid-column:1/-1}.banner-field label{font-size:12px;font-weight:700;color:#385367}.banner-field textarea{min-height:180px;resize:vertical}.banner-help{font-size:11px;color:#728595}
.banner-form-actions{display:flex;justify-content:space-between;gap:10px;align-items:center;padding-top:18px;margin-top:18px;border-top:1px solid #e4ebf0}
.banner-toast{position:fixed;right:22px;bottom:22px;z-index:1100;background:#18344a;color:white;padding:12px 16px;border-radius:9px;box-shadow:0 8px 25px #10253633;display:none;max-width:min(420px,calc(100vw - 44px));font-size:13px}
.banner-toast.error{background:#a12626}
@media(max-width:760px){.banner-page{padding:18px 12px 35px}.banner-heading{flex-direction:column}.banner-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.banner-form-grid{grid-template-columns:1fr}.banner-field.full{grid-column:auto}.banner-toolbar select{flex:1}.banner-dialog-body{padding:16px}}
</style>

<div class="banner-page" id="bannerWorkspace"
     data-api="{{ url('/api/v1/manage/banners') }}"
     data-timezone="{{ $organization->timezone ?: config('app.timezone') }}"
     data-can-create="{{ !empty($permissions['banners.create']) ? '1' : '0' }}"
     data-can-update="{{ !empty($permissions['banners.update']) ? '1' : '0' }}"
     data-can-publish="{{ !empty($permissions['banners.publish']) ? '1' : '0' }}"
     data-can-schedule="{{ !empty($permissions['banners.schedule']) ? '1' : '0' }}"
     data-can-delete="{{ !empty($permissions['banners.delete']) ? '1' : '0' }}"
     data-can-archive="{{ !empty($permissions['banners.archive']) ? '1' : '0' }}"
     data-can-media="{{ !empty($permissions['banners.manage_media']) ? '1' : '0' }}"
     data-can-audiences="{{ !empty($permissions['banners.manage_audiences']) ? '1' : '0' }}"
     data-can-pin="{{ !empty($permissions['banners.pin']) ? '1' : '0' }}">
    <div class="banner-heading">
        <div>
            <div class="banner-eyebrow">Organization workspace</div>
            <h1>Banners</h1>
            <p class="banner-subtitle">Create, manage and publish image banners and restricted announcements.</p>
        </div>
        @if (!empty($permissions['banners.create']) && !empty($permissions['banners.manage_media']))
            <button class="banner-btn primary" id="createBannerBtn" type="button">＋ Create banner</button>
        @endif
    </div>

    <div class="banner-stats">
        <div class="banner-stat"><span>All banners</span><strong id="statAll">—</strong></div>
        <div class="banner-stat"><span>Published</span><strong id="statPublished">—</strong></div>
        <div class="banner-stat"><span>Drafts</span><strong id="statDraft">—</strong></div>
        <div class="banner-stat"><span>Scheduled</span><strong id="statScheduled">—</strong></div>
    </div>

    <section class="banner-panel">
        <div class="banner-toolbar">
            <input class="search" id="bannerSearch" type="search" placeholder="Search banners by title or description…" aria-label="Search banner">
            <select id="bannerStatus" aria-label="Filter by status">
                <option value="">All statuses</option><option value="draft">Draft</option><option value="scheduled">Scheduled</option><option value="published">Published</option><option value="archived">Archived</option>
            </select>
            <select id="bannerVisibility" aria-label="Filter by visibility">
                <option value="">All visibility</option><option value="public">Public</option><option value="restricted">Restricted</option>
            </select>
            <button class="banner-btn" id="refreshBannerBtn" type="button">Refresh</button>
        </div>
        <div class="banner-table-wrap">
            <table class="banner-table">
                <thead><tr><th>Banner</th><th>Status</th><th>Visibility</th><th>Last updated</th><th>Actions</th></tr></thead>
                <tbody id="bannerRows"><tr><td colspan="5" class="banner-empty">Loading banner…</td></tr></tbody>
            </table>
        </div>
        <div id="bannerPagination" class="banner-toolbar" style="justify-content:space-between;margin:14px 0 0">
            <span class="banner-help" id="bannerPageInfo"></span><div style="display:flex;gap:8px"><button class="banner-btn" id="prevPage" type="button">Previous</button><button class="banner-btn" id="nextPage" type="button">Next</button></div>
        </div>
    </section>
</div>

<div class="banner-modal" id="bannerEditorModal" role="dialog" aria-modal="true" aria-labelledby="bannerEditorTitle">
    <div class="banner-dialog">
        <div class="banner-dialog-head"><h2 id="bannerEditorTitle">Create banner</h2><button class="banner-btn" id="closeBannerEditor" type="button">✕</button></div>
        <form id="bannerEditorForm" class="banner-dialog-body">
            <input type="hidden" id="bannerId">
            <div class="banner-form-grid">
                <div class="banner-field full"><label for="bannerTitle">Title *</label><input id="bannerTitle" maxlength="220" required></div>
                <div class="banner-field full"><label for="bannerSummary">Summary</label><textarea id="bannerSummary" maxlength="500" style="min-height:76px" placeholder="Short description shown with the banner"></textarea></div>
                <div class="banner-field"><label for="bannerVisibilityInput">Visibility *</label><select id="bannerVisibilityInput" required><option value="public">Public</option><option value="restricted">Restricted audience</option></select></div>
                <div class="banner-field"><label for="bannerCategories">Categories</label><select id="bannerCategories" multiple style="min-height:90px"></select><span class="banner-help">Hold Ctrl / Cmd to select multiple.</span></div>
                <div class="banner-field full" id="bannerAudienceFields" style="display:none;border:1px solid #d8e5ed;border-radius:10px;padding:13px">
                    <label>Restricted audience *</label>
                    <div class="banner-field"><label for="audienceType">Member audience</label><select id="audienceType"><option value="all_members">All active members</option><option value="unit">A specific unit</option></select></div>
                    <div class="banner-field" id="audienceUnitWrap" style="display:none;margin-top:10px"><label for="audienceUnitId">Unit ID</label><input id="audienceUnitId" type="number" min="1" placeholder="Enter unit ID"></div>
                    <span class="banner-help">Restricted banners require an audience. Unit IDs are validated against this organization.</span>
                </div>
                <div class="banner-field"><label for="bannerLinkType">Link type *</label><select id="bannerLinkType" required><option value="internal">Internal</option><option value="external">External</option></select></div>
                <div class="banner-field"><label for="bannerLinkUrl">Destination URL *</label><input id="bannerLinkUrl" maxlength="2048" required placeholder="/organization/events or https://example.com"><span class="banner-help">Internal links must start with /. External links must use HTTPS.</span></div>
                <div class="banner-field"><label for="bannerFeaturedImage">Banner image *</label><input id="bannerFeaturedImage" type="file" accept="image/jpeg,image/png,image/webp" {{ empty($permissions['banners.manage_media']) ? 'disabled' : '' }}><span class="banner-help">JPEG, PNG or WebP; maximum 10 MB. Required before publication.</span></div>
                <div class="banner-field"><label for="bannerNotify">Publication notification</label><label style="display:flex;align-items:center;gap:8px;font-weight:500"><input id="bannerNotify" type="checkbox" style="width:auto"> Notify eligible users when published</label></div>
            </div>
            <div class="banner-form-actions">
                <span class="banner-help" id="bannerEditorHint">Save as draft. You can publish or schedule it afterwards.</span>
                <div style="display:flex;gap:8px"><button class="banner-btn" id="cancelBannerEditor" type="button">Cancel</button><button class="banner-btn primary" id="saveBannerBtn" type="submit">Save draft</button></div>
            </div>
        </form>
    </div>
</div>
<div class="banner-modal" id="bannerScheduleModal" role="dialog" aria-modal="true" aria-labelledby="scheduleTitle">
    <div class="banner-dialog" style="max-width:480px">
        <div class="banner-dialog-head"><h2 id="scheduleTitle">Schedule publication</h2><button class="banner-btn" id="closeSchedule" type="button">✕</button></div>
        <form id="scheduleForm" class="banner-dialog-body">
            <input type="hidden" id="scheduleBannerId">
            <div class="banner-field"><label for="scheduleAt">Publish at ({{ $organization->timezone ?: config('app.timezone') }})</label><input id="scheduleAt" type="datetime-local" required><span class="banner-help">The time is interpreted in your organization's timezone.</span></div>
            <div class="banner-form-actions"><span></span><div style="display:flex;gap:8px"><button class="banner-btn" type="button" id="cancelSchedule">Cancel</button><button class="banner-btn primary" type="submit">Schedule</button></div></div>
        </form>
    </div>
</div>
<div class="banner-toast" id="bannerToast" role="status"></div>

<script>
(() => {
    const root = document.getElementById('bannerWorkspace');
    if (!root) return;
    const api = root.dataset.api;
    const timezone = root.dataset.timezone;
    const can = key => root.dataset['can' + key] === '1';
    const $ = id => document.getElementById(id);
    let page = 1, lastPage = 1, rows = [], categories = [];
    const headers = {'Accept':'application/json','Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'};
    const toast = (message, error=false) => {
        const el=$('bannerToast'); el.textContent=message; el.classList.toggle('error',error); el.style.display='block';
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
        return `<button type="button" class="banner-btn ${extra}" data-action="${action}" data-id="${id}">${label}</button>`;
    }
    function render() {
        const body=$('bannerRows');
        if(!rows.length){body.innerHTML='<tr><td colspan="5" class="banner-empty"><strong>No banners found</strong>Create your first banner or change the filters.</td></tr>';return;}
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
                <td><div class="banner-title">${escapeHtml(item.title)}</div><div class="banner-meta">${escapeHtml(item.summary||'No summary')} · #${item.id}</div></td>
                <td><span class="banner-status ${escapeHtml(status)}">${escapeHtml(status)}</span>${item.scheduled_at?`<div class="banner-meta">${date(item.scheduled_at)}</div>`:''}</td>
                <td>${escapeHtml(item.visibility?.value||item.visibility||'public')}</td>
                <td>${date(item.updated_at||item.created_at)}</td>
                <td><div class="banner-actions">${actions||'<span class="banner-help">No actions available</span>'}</div></td>
            </tr>`;
        }).join('');
    }
    async function load() {
        $('bannerRows').innerHTML='<tr><td colspan="5" class="banner-empty">Loading banner…</td></tr>';
        const params=new URLSearchParams({page:String(page)});
        if($('bannerSearch').value.trim())params.set('search',$('bannerSearch').value.trim());
        if($('bannerStatus').value)params.set('status',$('bannerStatus').value);
        if($('bannerVisibility').value)params.set('visibility',$('bannerVisibility').value);
        try{
            const result=await request(`${api}?${params}`);
            rows=result.data||[];lastPage=result.last_page||1;render();
            $('bannerPageInfo').textContent=`Page ${result.current_page||1} of ${lastPage} · ${result.total||0} banners`;
            $('prevPage').disabled=page<=1;$('nextPage').disabled=page>=lastPage;
            // Stats reflect the currently loaded organization-wide counts when all records fit one page.
            if(!params.has('status')&&!params.has('visibility')&&!params.has('search')){
                $('statAll').textContent=result.total??rows.length;
                $('statPublished').textContent=rows.filter(x=>(x.status?.value||x.status)==='published').length+(result.total>rows.length?' +':'');
                $('statDraft').textContent=rows.filter(x=>(x.status?.value||x.status)==='draft').length+(result.total>rows.length?' +':'');
                $('statScheduled').textContent=rows.filter(x=>(x.status?.value||x.status)==='scheduled').length+(result.total>rows.length?' +':'');
            }
        }catch(error){$('bannerRows').innerHTML=`<tr><td colspan="5" class="banner-empty">${escapeHtml(error.message)}</td></tr>`;toast(error.message,true);}
    }
    async function loadCategories() {
        if(!can('Update')&&!can('Create'))return;
        try{categories=await request(`${api}/categories`);$('bannerCategories').innerHTML=categories.filter(c=>c.is_active).map(c=>`<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');}
        catch(e){/* Category permission may be unavailable to this role. */}
    }
    function resetForm(item=null) {
        $('bannerEditorForm').reset();$('bannerFeaturedImage').value='';$('bannerId').value=item?.id||'';
        $('bannerTitle').value=item?.title||'';$('bannerSummary').value=item?.summary||'';
        $('bannerLinkType').value=item?.link_type||'internal';$('bannerLinkUrl').value=item?.link_url||'';$('bannerNotify').checked=!!item?.notification_enabled;
        $('bannerVisibilityInput').value=item?.visibility?.value||item?.visibility||'public';
        [...$('bannerCategories').options].forEach(o=>o.selected=(item?.categories||[]).some(c=>Number(c.id)===Number(o.value)));
        $('bannerAudienceFields').style.display=$('bannerVisibilityInput').value==='restricted'&&can('Audiences')?'block':'none';
        $('audienceUnitWrap').style.display=$('audienceType').value==='unit'?'flex':'none';
        $('bannerEditorTitle').textContent=item?'Edit banner':'Create banner';
        $('bannerEditorHint').textContent=item?(item.media?.featured_image?'Current image is saved. Choose a file to replace it.':`Banner #${item.id} has no image yet.`):'Save as draft. Upload an image before publishing or scheduling.';
        $('saveBannerBtn').textContent=item?'Save changes':'Save draft';
    }
    async function edit(id) {
        try{const item=await request(`${api}/${id}`);resetForm(item);showModal('bannerEditorModal');}
        catch(e){toast(e.message,true);}
    }
    $('createBannerBtn')?.addEventListener('click',()=>{resetForm();showModal('bannerEditorModal');});
    ['closeBannerEditor','cancelBannerEditor'].forEach(id=>$(id).addEventListener('click',()=>hideModal('bannerEditorModal')));
    $('bannerEditorModal').addEventListener('click',e=>{if(e.target===$('bannerEditorModal'))hideModal('bannerEditorModal');});
    $('bannerVisibilityInput').addEventListener('change',()=>{$('bannerAudienceFields').style.display=$('bannerVisibilityInput').value==='restricted'&&can('Audiences')?'block':'none';});
    $('audienceType').addEventListener('change',()=>{$('audienceUnitWrap').style.display=$('audienceType').value==='unit'?'flex':'none';});
    $('bannerEditorForm').addEventListener('submit',async e=>{
        e.preventDefault();
        const id=$('bannerId').value;
        if(!id && !$('bannerFeaturedImage').files[0]){toast('Choose a banner image before saving.',true);return;}
        if(!id && !can('Media')){toast('You need banner media permission to create a banner.',true);return;}
        const payload={title:$('bannerTitle').value.trim(),summary:$('bannerSummary').value.trim(),
            link_type:$('bannerLinkType').value,link_url:$('bannerLinkUrl').value.trim(),
            visibility:$('bannerVisibilityInput').value,notification_enabled:$('bannerNotify').checked,
            category_ids:[...$('bannerCategories').selectedOptions].map(o=>Number(o.value))};
        const button=$('saveBannerBtn');button.disabled=true;
        try{
            const saved=await request(id?`${api}/${id}`:api,{method:id?'PUT':'POST',body:JSON.stringify(payload)});
            const banner=saved.banner||saved;
            if(payload.visibility==='restricted'&&can('Audiences')){
                const type=$('audienceType').value;
                const target={provider:'member',type};
                if(type==='unit')target.id=Number($('audienceUnitId').value);
                await request(`${api}/${banner.id}/audiences`,{method:'PUT',body:JSON.stringify({audiences:[target]})});
            }
            const image=$('bannerFeaturedImage').files[0];
            if(image&&can('Media')){
                const form=new FormData();form.append('image',image);
                const response=await fetch(`${api}/${banner.id}/media/featured`,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:form});
                const data=await response.json().catch(()=>({}));
                if(!response.ok)throw new Error(data.message||'Banner saved, but image upload failed.');
            }
            hideModal('bannerEditorModal');toast(id?'Banner updated.':'Banner saved as draft.');page=1;await load();
        }catch(error){toast(error.message,true);}finally{button.disabled=false;}
    });
    $('bannerRows').addEventListener('click',async e=>{
        const button=e.target.closest('[data-action]');if(!button)return;
        const {action,id}=button.dataset;
        try{
            if(action==='edit'){await edit(id);return;}
            if(action==='schedule'){$('scheduleBannerId').value=id;$('scheduleAt').value='';showModal('bannerScheduleModal');return;}
            if(action==='delete'&&!confirm('Permanently delete this banner?'))return;
            if(action==='archive'&&!confirm('Archive this banner?'))return;
            if(action==='publish'&&!confirm('Publish this banner now?'))return;
            let result;
            if(action==='publish')result=await request(`${api}/${id}/publish`,{method:'POST'});
            if(action==='unschedule')result=await request(`${api}/${id}/schedule`,{method:'DELETE'});
            if(action==='archive')result=await request(`${api}/${id}/archive`,{method:'POST'});
            if(action==='restore')result=await request(`${api}/${id}/restore`,{method:'POST'});
            if(action==='delete')result=await request(`${api}/${id}`,{method:'DELETE'});
            if(action==='pin'){
                const item=rows.find(x=>String(x.id)===id);result=await request(`${api}/${id}/pin`,{method:'PATCH',body:JSON.stringify({is_pinned:!item.is_pinned})});
            }
            toast('Banner updated successfully.');await load();
        }catch(error){toast(error.message,true);}
    });
    ['closeSchedule','cancelSchedule'].forEach(id=>$(id).addEventListener('click',()=>hideModal('bannerScheduleModal')));
    $('scheduleForm').addEventListener('submit',async e=>{
        e.preventDefault();const id=$('scheduleBannerId').value,scheduled_at=$('scheduleAt').value;
        try{await request(`${api}/${id}/schedule`,{method:'POST',body:JSON.stringify({scheduled_at})});hideModal('bannerScheduleModal');toast('Publication scheduled.');await load();}
        catch(error){toast(error.message,true);}
    });
    $('refreshBannerBtn').addEventListener('click',()=>load());
    $('bannerStatus').addEventListener('change',()=>{page=1;load();});
    $('bannerVisibility').addEventListener('change',()=>{page=1;load();});
    let searchTimer; $('bannerSearch').addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(()=>{page=1;load();},350);});
    $('prevPage').addEventListener('click',()=>{if(page>1){page--;load();}});
    $('nextPage').addEventListener('click',()=>{if(page<lastPage){page++;load();}});
    loadCategories();load();
})();
</script>
@endcomponent
