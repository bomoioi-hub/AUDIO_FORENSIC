@props(['id', 'title', 'action' => null, 'method' => 'POST', 'submit' => 'Simpan', 'files' => false, 'size' => '', 'danger' => false, 'ajax' => false])
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-t" aria-hidden="true"><div class="modal-dialog {{ $size }}">
    <form class="modal-content" method="{{ $ajax ? 'get' : 'post' }}" @if ($action) action="{{ $action }}" @endif @if ($files) enctype="multipart/form-data" @endif @if ($ajax) data-ajax="1" @endif>
        @unless ($ajax) @csrf @if ($method !== 'POST') @method($method) @endif @endunless
        <div class="modal-header"><h2 class="modal-title" id="{{ $id }}-t">{{ $title }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body">{{ $slot }}</div>
        <div class="modal-footer"><button type="button" class="btn btn-quiet" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn {{ $danger ? 'btn-danger' : 'btn-primary' }}">{{ $submit }}</button></div>
    </form>
</div></div>
