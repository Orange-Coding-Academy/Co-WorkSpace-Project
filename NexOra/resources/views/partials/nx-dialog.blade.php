{{-- NexOra popup dialogs: replaces the browser alert()/confirm() boxes. Include inside <head>. --}}
<link rel="stylesheet" href="{{ asset('css/nexora/nx-dialog.css') }}?v={{ @filemtime(public_path('css/nexora/nx-dialog.css')) }}">
<script src="{{ asset('js/nexora/nx-dialog.js') }}?v={{ @filemtime(public_path('js/nexora/nx-dialog.js')) }}"></script>
