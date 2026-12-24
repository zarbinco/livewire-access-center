<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Access Center workbench</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 32rem; margin: 3rem auto; padding: 0 1rem; color: #1f2328; }
        form { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: .75rem 0; border-bottom: 1px solid #e3e6ea; }
        small { color: #59636e; }
        button { padding: .4rem .9rem; border-radius: .5rem; border: 1px solid #c8ced6; background: #fff; cursor: pointer; }
    </style>
</head>
<body>
    <h1>Sign in as</h1>
    <p><small>Sample people from the workbench seeder. Only a super admin can open the Access Center until you define the gates.</small></p>
    @foreach ($people as $person)
        <form method="post" action="{{ route('workbench.login', $person) }}">
            @csrf
            <span>{{ $person->name }}<br><small>{{ $person->roles->pluck('name')->join(', ') ?: 'no role' }}</small></span>
            <button type="submit">Sign in</button>
        </form>
    @endforeach
</body>
</html>
