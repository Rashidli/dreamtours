{{-- Image field with a real preview: upload a file or paste a URL / stored file name.
     Form fields: $field (file upload) and {$field}_path (URL or stored file name). The thumbnail previews a newly chosen file before saving.
     $field, $label, $current (raw stored value), $preview (resolved url), $hint (optional), $cols (optional, default 12), $accept --}}
<div class="col-md-{{ $cols ?? 12 }} mb-3 cms-media" data-cms-media>
  <label class="fw-semibold" for="cms-media-{{ $field }}">{{ $label }}</label>
  <div class="cms-media-row">
    @if(!empty($preview))
      <a href="{{ $preview }}" target="_blank" rel="noopener" class="cms-media-thumb" title="Open the current image" data-cms-media-thumb><img src="{{ $preview }}" alt=""></a>
    @else
      <span class="cms-media-thumb cms-media-thumb-empty" data-cms-media-thumb><i class="ri-image-line" aria-hidden="true"></i></span>
    @endif
    <div class="cms-media-inputs">
      <input type="file" class="form-control" id="cms-media-{{ $field }}" name="{{ $field }}" accept="{{ $accept ?? 'image/*,.heic,.heif' }}">
      <input class="form-control mt-2" name="{{ $field }}_path" value="{{ old($field.'_path', $current) }}" placeholder="or paste an image URL / stored file name" aria-label="{{ $label }}: image URL or stored file name">
    </div>
  </div>
  <div class="form-text cms-media-note" data-cms-media-note hidden></div>
  @if(!empty($hint))<div class="form-text">{{ $hint }}</div>@endif
</div>
@once
<script>
// Live preview: the thumbnail shows the chosen file (or a pasted URL) before saving; clearing it brings the current image back.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-cms-media]').forEach(function (box) {
    var file = box.querySelector('input[type=file]'), path = box.querySelector('input[name$="_path"]'), note = box.querySelector('[data-cms-media-note]');
    var original = box.querySelector('[data-cms-media-thumb]').outerHTML, originalPath = path ? path.value : '', objectUrl = null;
    function show(html, msg) {
      if (objectUrl && html.indexOf(objectUrl) === -1) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
      box.querySelector('[data-cms-media-thumb]').outerHTML = html;
      note.textContent = msg || ''; note.hidden = !msg;
    }
    function img(src) { var i = document.createElement('img'); i.src = src; i.alt = ''; return '<span class="cms-media-thumb" data-cms-media-thumb>' + i.outerHTML + '</span>'; }
    function refresh() {
      var f = file.files && file.files[0];
      if (f) {
        if (/^image\/(jpeg|png|gif|webp|avif|svg\+xml)$/.test(f.type)) { if (objectUrl) URL.revokeObjectURL(objectUrl); objectUrl = URL.createObjectURL(f); show(img(objectUrl), 'New image: ' + f.name + ' (saved when you save the form).'); }
        else show('<span class="cms-media-thumb cms-media-thumb-empty" data-cms-media-thumb><i class="ri-file-image-line" aria-hidden="true"></i></span>', 'New file: ' + f.name + '. The preview appears after saving.');
        return;
      }
      var v = path ? path.value.trim() : '';
      if (v && v !== originalPath.trim() && /^https?:\/\//i.test(v)) { show(img(v), 'Preview of the pasted URL (saved when you save the form).'); return; }
      show(original, '');
    }
    file.addEventListener('change', refresh);
    if (path) path.addEventListener('input', refresh);
  });
});
</script>
@endonce
