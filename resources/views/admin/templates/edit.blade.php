@extends('layouts.app')
@section('title', 'Edit Template')
@section('content')
<!-- Quill Rich Text Editor CSS -->
<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">

<div class="custom-card">
    <h2>Edit Message Template</h2>
    <form action="{{ route('templates.update', $template->id) }}" method="POST" id="templateForm" style="margin-top: 20px;">
        @csrf
        <div class="form-group">
            <label>Template Name</label>
            <input type="text" name="name" class="form-control" value="{{ $template->name }}" required>
        </div>
        <div class="form-group">
            <label>Subject Line</label>
            <input type="text" name="subject" class="form-control" value="{{ $template->subject }}" required>
        </div>

        <!-- Helpful Placeholder Hints -->
        <div style="background: #0f172a; color: #38bdf8; padding: 15px; border-radius: 8px; margin-bottom: 15px; font-size: 0.85rem;">
            <strong>Available Keywords:</strong> <br>
            <code>@{{first_name}}</code>, <code>@{{last_name}}</code>, <code>@{{email}}</code>, <code>@{{college_name}}</code>, <code>@{{set_password_link}}</code>, <code>@{{link_valid_hours}}</code>
            <br><span style="color:#94a3b8;">No password is ever emailed. The person sets their own password through <code>@{{set_password_link}}</code>. If you leave it out, a standard "set your password" link is added at the end automatically. The old <code>@{{password}}</code> keyword now shows nothing.</span>
        </div>

        <div class="form-group">
            <label>Template Content</label>
            <!-- Quill Editor Container -->
            <div id="editor" style="height: 300px; background: white; color: black;">
                {!! $template->content !!}
            </div>
            <!-- Hidden Input to store the editor content -->
            <input type="hidden" name="content" id="content">
        </div>

        <div style="display: flex; gap: 10px;">
            <button type="submit" class="btn-primary">Update Template</button>
            <a href="{{ route('templates.index') }}" class="btn-primary" style="background: #64748b; text-decoration: none;">Cancel</a>
        </div>
    </form>
</div>

<!-- Quill Editor Script -->
<script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
<script>
    var quill = new Quill('#editor', { theme: 'snow' });
    var form = document.getElementById('templateForm');

    form.onsubmit = function() {
        // Populating the hidden field with HTML from Quill
        var content = document.querySelector('input[name=content]');
        content.value = quill.root.innerHTML;
    };
</script>
@endsection