<?php
// notes.php

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'notes_db');

function db() {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8', DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE IF NOT EXISTS notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            body TEXT NOT NULL,
            category VARCHAR(60) DEFAULT '',
            pinned TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
    }
    return $pdo;
}

function out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

if (isset($_GET['api'])) {
    $m = $_SERVER['REQUEST_METHOD'];
    $pdo = db();

    if ($m === 'GET') {
        if (!empty($_GET['id'])) {
            $s = $pdo->prepare('SELECT * FROM notes WHERE id=?');
            $s->execute([(int)$_GET['id']]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            $r ? out($r) : out(['error'=>'Not found'], 404);
        }
        $q = '%'.($_GET['q'] ?? '').'%';
        $cat = $_GET['cat'] ?? '';
        if ($cat) {
            $s = $pdo->prepare('SELECT id,title,category,pinned,updated_at FROM notes WHERE category=? AND (title LIKE ? OR body LIKE ?) ORDER BY pinned DESC, updated_at DESC LIMIT 100');
            $s->execute([$cat, $q, $q]);
        } else {
            $s = $pdo->prepare('SELECT id,title,category,pinned,updated_at FROM notes WHERE title LIKE ? OR body LIKE ? ORDER BY pinned DESC, updated_at DESC LIMIT 100');
            $s->execute([$q, $q]);
        }
        out($s->fetchAll(PDO::FETCH_ASSOC));
    }

    if ($m === 'POST') {
        $d = json_decode(file_get_contents('php://input'), true);
        if (empty($d['title']) || empty($d['body'])) out(['error'=>'title and body required'], 400);
        $s = $pdo->prepare('INSERT INTO notes (title,body,category,pinned) VALUES (?,?,?,?)');
        $s->execute([trim($d['title']), trim($d['body']), trim($d['category']??''), (int)($d['pinned']??0)]);
        out(['id' => $pdo->lastInsertId()], 201);
    }

    if ($m === 'PUT') {
        $d = json_decode(file_get_contents('php://input'), true);
        if (empty($d['id'])) out(['error'=>'id required'], 400);
        // pin toggle only
        if (isset($d['pinned']) && count($d) === 2) {
            $pdo->prepare('UPDATE notes SET pinned=? WHERE id=?')->execute([(int)$d['pinned'], (int)$d['id']]);
            out(['ok'=>true]);
        }
        if (empty($d['title']) || empty($d['body'])) out(['error'=>'title and body required'], 400);
        $pdo->prepare('UPDATE notes SET title=?,body=?,category=?,pinned=? WHERE id=?')
            ->execute([trim($d['title']), trim($d['body']), trim($d['category']??''), (int)($d['pinned']??0), (int)$d['id']]);
        out(['ok'=>true]);
    }

    if ($m === 'DELETE') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) out(['error'=>'id required'], 400);
        $pdo->prepare('DELETE FROM notes WHERE id=?')->execute([$id]);
        out(['ok'=>true]);
    }

    out(['error'=>'Bad request'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Notes</title>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Arial,sans-serif;background:#eef0f3;color:#222;min-height:100vh}
#app{display:flex;height:100vh;overflow:hidden}

/* sidebar */
#sidebar{width:240px;background:#2b2d30;color:#ccc;display:flex;flex-direction:column;flex-shrink:0}
#sidebar-header{padding:14px 14px 10px;border-bottom:1px solid #3e4044}
#sidebar-header h2{color:#fff;font-size:1rem;letter-spacing:1px;margin-bottom:10px}
#btn-new{width:100%;padding:7px;background:#4a90d9;color:#fff;border:none;cursor:pointer;font-size:0.88rem}
#btn-new:hover{background:#357abD}
#search-wrap{padding:10px 14px;border-bottom:1px solid #3e4044}
#search{width:100%;padding:6px 8px;background:#3e4044;border:none;color:#fff;font-size:0.85rem}
#search::placeholder{color:#888}
#cat-filter{padding:10px 14px;border-bottom:1px solid #3e4044}
#cat-filter label{font-size:0.75rem;color:#888;display:block;margin-bottom:4px}
#cat-sel{width:100%;padding:5px;background:#3e4044;border:none;color:#fff;font-size:0.83rem}
#note-count{padding:8px 14px;font-size:0.75rem;color:#666}

/* list pane */
#list-pane{width:260px;background:#f7f7f7;border-right:1px solid #ddd;display:flex;flex-direction:column;flex-shrink:0}
#list-pane-header{padding:10px 12px;border-bottom:1px solid #ddd;font-size:0.8rem;color:#888;font-weight:bold;text-transform:uppercase;letter-spacing:0.5px}
#notes-list{flex:1;overflow-y:auto}
.note-item{padding:12px 12px 10px;border-bottom:1px solid #e5e5e5;cursor:pointer;position:relative}
.note-item:hover{background:#efefef}
.note-item.active{background:#dce8f7}
.note-item .n-title{font-size:0.9rem;font-weight:bold;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#222}
.note-item .n-meta{font-size:0.72rem;color:#999;margin-top:3px}
.note-item .n-preview{font-size:0.78rem;color:#666;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.note-item .pin-dot{position:absolute;top:10px;right:8px;width:7px;height:7px;background:#4a90d9;border-radius:50%}
#empty-list{padding:20px 12px;font-size:0.85rem;color:#aaa}

/* editor pane */
#editor-pane{flex:1;display:flex;flex-direction:column;background:#fff;overflow:hidden}
#editor-toolbar{padding:10px 16px;border-bottom:1px solid #ddd;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
#editor-toolbar button{padding:5px 13px;border:1px solid #ccc;background:#f5f5f5;cursor:pointer;font-size:0.82rem}
#editor-toolbar button:hover{background:#e5e5e5}
#btn-save-note{background:#4a90d9;color:#fff;border-color:#4a90d9}
#btn-save-note:hover{background:#357abD}
#btn-del-note{background:#c0392b;color:#fff;border-color:#c0392b}
#btn-del-note:hover{background:#a93226}
#f-title{flex:1;min-width:160px;padding:5px 8px;border:1px solid #ddd;font-size:0.92rem}
#editor-meta{display:flex;gap:8px;align-items:center;padding:8px 16px;border-bottom:1px solid #eee;flex-wrap:wrap}
#editor-meta label{font-size:0.78rem;color:#888}
#f-cat{padding:4px 8px;border:1px solid #ddd;font-size:0.82rem;width:140px}
#f-pinned-wrap{display:flex;align-items:center;gap:5px;font-size:0.82rem;color:#555}
#f-pinned{cursor:pointer}
#editor-meta .note-dates{margin-left:auto;font-size:0.72rem;color:#bbb}
#f-body{flex:1;padding:16px;border:none;resize:none;font-size:0.95rem;font-family:Arial,sans-serif;line-height:1.65;outline:none;color:#222}
#no-note{flex:1;display:flex;align-items:center;justify-content:center;color:#ccc;font-size:0.95rem}

/* screens */
.pane{display:flex}
#editor-pane.hidden{display:none}
#no-note.hidden{display:none}

/* toast */
#toast{position:fixed;bottom:18px;right:18px;background:#2b2d30;color:#fff;padding:8px 18px;font-size:0.83rem;opacity:0;transition:opacity 0.25s;pointer-events:none}
#toast.show{opacity:1}
</style>
</head>
<body>
<div id="app">

  <!-- Sidebar -->
  <div id="sidebar">
    <div id="sidebar-header">
      <h2>NOTES</h2>
      <button id="btn-new" onclick="newNote()">+ New Note</button>
    </div>
    <div id="search-wrap">
      <input id="search" type="text" placeholder="Search..." oninput="debounce(this.value)">
    </div>
    <div id="cat-filter">
      <label>Filter by category</label>
      <select id="cat-sel" onchange="loadList()">
        <option value="">All</option>
      </select>
    </div>
    <div id="note-count"></div>
  </div>

  <!-- List pane -->
  <div id="list-pane">
    <div id="list-pane-header">All Notes</div>
    <div id="notes-list"></div>
    <div id="empty-list" style="display:none">No notes found.</div>
  </div>

  <!-- Editor pane -->
  <div id="editor-pane" class="hidden">
    <div id="editor-toolbar">
      <input id="f-title" type="text" placeholder="Note title" maxlength="200">
      <button id="btn-save-note" onclick="saveNote()">Save</button>
      <button id="btn-del-note" onclick="deleteNote()" style="display:none">Delete</button>
      <button onclick="closeEditor()">Cancel</button>
    </div>
    <div id="editor-meta">
      <label>Category:</label>
      <input id="f-cat" type="text" placeholder="e.g. Work" maxlength="60">
      <div id="f-pinned-wrap">
        <input type="checkbox" id="f-pinned"> <label for="f-pinned">Pin</label>
      </div>
      <span class="note-dates" id="note-dates"></span>
    </div>
    <textarea id="f-body" placeholder="Write your note here..."></textarea>
  </div>
  <div id="no-note">Select a note or create a new one.</div>

</div>
<div id="toast"></div>

<script>
const API = '?api=1';
let notes = [];
let activeId = null;
let searchTimer = null;
const cats = new Set();

function $(id){ return document.getElementById(id); }

function toast(msg){
  const t=$('toast'); t.textContent=msg; t.classList.add('show');
  setTimeout(()=>t.classList.remove('show'),2000);
}

function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

function fmtDate(s){
  if(!s) return '';
  const d=new Date(s);
  return d.toLocaleDateString('en-GB',{day:'2-digit',month:'short',year:'numeric'});
}

async function loadList(){
  const q=encodeURIComponent($('search').value);
  const cat=encodeURIComponent($('cat-sel').value);
  const res=await fetch(API+'&q='+q+'&cat='+cat);
  notes=await res.json();
  renderList();
  rebuildCats();
}

function renderList(){
  const list=$('notes-list');
  const empty=$('empty-list');
  list.innerHTML='';
  if(!notes.length){ empty.style.display=''; $('note-count').textContent=''; return; }
  empty.style.display='none';
  $('note-count').textContent=notes.length+' note'+(notes.length!==1?'s':'');
  notes.forEach(n=>{
    const div=document.createElement('div');
    div.className='note-item'+(n.id==activeId?' active':'');
    div.dataset.id=n.id;
    div.innerHTML=`
      ${n.pinned=='1'||n.pinned===1?'<span class="pin-dot"></span>':''}
      <div class="n-title">${esc(n.title)}</div>
      <div class="n-meta">${esc(n.category||'Uncategorized')} &middot; ${fmtDate(n.updated_at)}</div>`;
    div.onclick=()=>openNote(n.id);
    list.appendChild(div);
  });
}

function rebuildCats(){
  notes.forEach(n=>{ if(n.category) cats.add(n.category); });
  const sel=$('cat-sel');
  const cur=sel.value;
  sel.innerHTML='<option value="">All</option>';
  [...cats].sort().forEach(c=>{
    const o=document.createElement('option');
    o.value=c; o.textContent=c;
    if(c===cur) o.selected=true;
    sel.appendChild(o);
  });
}

async function openNote(id){
  activeId=id;
  const res=await fetch(API+'&id='+id);
  const n=await res.json();
  $('editor-pane').classList.remove('hidden');
  $('no-note').classList.add('hidden');
  $('f-title').value=n.title;
  $('f-body').value=n.body;
  $('f-cat').value=n.category||'';
  $('f-pinned').checked=n.pinned=='1'||n.pinned===1;
  $('btn-del-note').style.display='';
  $('note-dates').textContent='Created: '+fmtDate(n.created_at)+' / Updated: '+fmtDate(n.updated_at);
  renderList();
}

function newNote(){
  activeId=null;
  $('editor-pane').classList.remove('hidden');
  $('no-note').classList.add('hidden');
  $('f-title').value='';
  $('f-body').value='';
  $('f-cat').value='';
  $('f-pinned').checked=false;
  $('btn-del-note').style.display='none';
  $('note-dates').textContent='';
  renderList();
  $('f-title').focus();
}

function closeEditor(){
  activeId=null;
  $('editor-pane').classList.add('hidden');
  $('no-note').classList.remove('hidden');
  renderList();
}

async function saveNote(){
  const title=$('f-title').value.trim();
  const body=$('f-body').value.trim();
  if(!title||!body){ toast('Title and body are required.'); return; }
  const payload={title,body,category:$('f-cat').value.trim(),pinned:$('f-pinned').checked?1:0};
  let res;
  if(activeId){
    payload.id=activeId;
    res=await fetch(API,{method:'PUT',body:JSON.stringify(payload)});
  } else {
    res=await fetch(API,{method:'POST',body:JSON.stringify(payload)});
    const d=await res.json();
    if(d.id) activeId=d.id;
  }
  toast(activeId&&payload.id?'Note updated.':'Note saved.');
  $('btn-del-note').style.display='';
  await loadList();
  renderList();
}

async function deleteNote(){
  if(!activeId) return;
  if(!confirm('Delete this note?')) return;
  await fetch(API+'&id='+activeId,{method:'DELETE'});
  toast('Note deleted.');
  closeEditor();
  await loadList();
}

function debounce(val){
  clearTimeout(searchTimer);
  searchTimer=setTimeout(()=>loadList(),280);
}

loadList();
</script>
</body>
</html>
