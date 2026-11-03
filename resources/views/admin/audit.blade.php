@extends('admin.layout')
@section('title','Audit log')
@section('content')
<header class="q-admin-heading"><p>SECURITY</p><h1>Admin audit log</h1><span>Recorded administrative actions and reasons.</span></header>
<section class="q-admin-panel"><div class="q-admin-table-wrap"><table><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Target</th><th>Reason</th><th>Changes</th></tr></thead><tbody>@forelse($rows as $row)<tr><td>{{ $row->created_at }}</td><td>{{ $row->email ?? 'System' }}</td><td>{{ $row->action }}</td><td>{{ $row->target_type }} {{ $row->target_id }}</td><td>{{ $row->reason }}</td><td><details><summary>View</summary><small>Before: {{ $row->before_json }}</small><br><small>After: {{ $row->after_json }}</small></details></td></tr>@empty<tr><td colspan="6">No audit events recorded yet.</td></tr>@endforelse</tbody></table></div>{{ $rows->links() }}</section>
@endsection
