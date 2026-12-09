@if(app()->environment('staging') || (app()->environment('local', 'testing') && config('database.connections.mariadb.database') === 'forest_booking'))
<div class="forest-login-note">
    <b>Tài khoản thử nghiệm</b>
    <div>Quản lý: <code>admin@forest.test</code> · Nhân viên: <code>thao@forest.test</code> · Kế toán: <code>finance@forest.test</code></div>
    <div>Mật khẩu: <code>ForestDemo!2026</code></div>
</div>
@endif
