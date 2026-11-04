@extends('layouts.app')
@section('title', 'Add Template')
@section('content')
<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">

<div class="custom-card">
    <h2>Add New Template</h2>
    <form action="{{ route('templates.store') }}" method="POST" id="templateForm">
        @csrf
        <div class="form-group">
            <label>Template Name</label>
            <input type="text" name="name" class="form-control" placeholder="e.g., Admin Credentials" required>
        </div>
        <div class="form-group">
            <label>Subject Line</label>
            <input type="text" name="subject" class="form-control" placeholder="Subject for the email" required>
        </div>
        
        <div style="background: #0f172a; color: #38bdf8; padding: 15px; border-radius: 8px; margin-bottom: 15px; font-size: 0.85rem;">
            <strong>Available Keywords:</strong> <br>
            <code>@{{first_name}}</code>, <code>@{{last_name}}</code>, <code>@{{email}}</code>, <code>@{{password}}</code>, <code>@{{college_name}}</code>
        </div>

        <div class="form-group">
            <label>Template Content</label>
            <div id="editor" style="height: 300px; background: white; color: black;"></div>
            <input type="hidden" name="content" id="content">
        </div>

        <button type="submit" class="btn-primary">Save Template</button>
    </form>
</div>

<script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
<script>
    var quill = new Quill('#editor', { theme: 'snow' });
    var form = document.getElementById('templateForm');
    form.onsubmit = function() {
        var content = document.querySelector('input[name=content]');
        content.value = quill.root.innerHTML;
    };
</script>
@endsection