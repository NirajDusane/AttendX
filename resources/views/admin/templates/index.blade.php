@extends('layouts.app')
@section('title', 'Email Templates')
@section('content')
<div class="custom-card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2>Message Templates</h2>
        <a href="{{ route('templates.create') }}" class="btn-primary">Create Template</a>
    </div>

    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="text-align: left; border-bottom: 2px solid var(--input-border); color: var(--text-secondary);">
                <th style="padding: 12px;">Template Name</th>
                <th>Subject</th>
                <th>Slug</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($templates as $template)
            <tr style="border-bottom: 1px solid var(--input-border);">
                <td style="padding: 12px;">{{ $template->name }}</td>
                <td>{{ $template->subject }}</td>
                <td><code>{{ $template->slug }}</code></td>
                <td>
                    <a href="{{ route('templates.edit', $template->id) }}" style="color: var(--primary-color); margin-right: 15px;">Edit</a>
                    <form action="{{ route('templates.destroy', $template->id) }}" method="POST" style="display: inline;" onsubmit="return confirm('Delete this template?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" style="background: none; border: none; cursor: pointer; color: #ef4444; font: inherit;">Delete</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection