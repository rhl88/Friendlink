<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>链接分组管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="groupFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label">状态</label>
                        <div class="layui-input-inline" style="width:120px;">
                            <select name="status">
                                <option value="">全部状态</option>
                                <option value="0">禁用</option>
                                <option value="1">启用</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 查询</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary"><i class="fa fa-refresh"></i> 重置</button>
                    </div>
                </div>
            </form>
            <table id="group-table" lay-filter="group-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="group-toolbar">
    <button class="layui-btn layui-btn-sm" lay-event="add"><i class="fa fa-plus"></i> 添加分组</button>
</script>

<script type="text/html" id="group-status-tpl">
@verbatim
{{# if(d.status == 1){ }}
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="group-status" {{ d.status == 1 ? 'checked' : '' }} />
{{# } else { }}
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="group-status" {{ d.status == 1 ? 'checked' : '' }} />
{{# } }}
@endverbatim
</script>

<script type="text/html" id="group-bar">
@verbatim
    <a class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
    <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'layer'], function(){
    var table = layui.table,
        form = layui.form,
        $ = layui.jquery,
        layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    var cols = [[
        { type: 'checkbox', fixed: 'left' },
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: '分组名称', field: 'name', minWidth: 150 },
        { title: '分组编码', field: 'code', width: 150 },
        { title: '链接数', field: 'links_count', align: 'center', width: 90 },
        { title: '排序', field: 'sort', align: 'center', width: 80, sort: true },
        { title: '状态', field: 'status', align: 'center', width: 100, templet: '#group-status-tpl' },
        { title: '操作', toolbar: '#group-bar', align: 'center', width: 130, fixed: 'right' }
    ]];

    var inst = table.render({
        elem: '#group-table',
        url: '/admin/friendlink/api/groups',
        page: { layout: ['count','prev','page','next','limit'], groups: 5, limit: 15, limits: [10,15,30,50] },
        cols: cols,
        skin: false,
        toolbar: '#group-toolbar',
        defaultToolbar: [{ title:'刷新', layEvent:'refresh', icon:'layui-icon-refresh' }, 'filter', 'print', 'exports'],
        parseData: function(res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.data && res.data.pagination ? res.data.pagination.total : 0,
                data: res.data ? res.data.items : []
            };
        }
    });

    form.on('switch(group-status)', function(obj) {
        var id = this.value;
        $.ajax({
            url: '/admin/friendlink/api/groups/' + id,
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({ status: obj.elem.checked ? 1 : 0 }),
            success: function(res) {
                if (res.code === 0) { layer.msg('状态更新成功', {icon:1}); }
                else { layer.msg(res.message, {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render(); }
            },
            error: function() { layer.msg('请求失败', {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render(); }
        });
    });

    form.on('submit(btnSearch)', function(data) {
        table.reload('group-table', { where: data.field, page: {curr:1} });
        return false;
    });

    table.on('toolbar(group-table)', function(obj) {
        if (obj.event === 'add') {
            openGroupForm();
        } else if (obj.event === 'refresh') {
            table.reload('group-table');
        }
    });

    table.on('tool(group-table)', function(obj) {
        if (obj.event === 'edit') {
            openGroupForm(obj.data);
        } else if (obj.event === 'del') {
            layer.confirm('确定删除此分组？分组下有链接时不可删除。', {icon:3}, function(idx) {
                layer.close(idx);
                var loadIdx = layer.load();
                $.ajax({ url:'/admin/friendlink/api/groups/'+obj.data.id, type:'DELETE', dataType:'json',
                    success: function(res) {
                        layer.close(loadIdx);
                        if (res.code === 0) { layer.msg('删除成功', {icon:1}, function(){ table.reload('group-table'); }); }
                        else { layer.msg(res.message, {icon:2}); }
                    },
                    error: function() { layer.close(loadIdx); layer.msg('请求失败', {icon:2}); }
                });
            });
        }
    });

    function openGroupForm(data) {
        var isEdit = !!data;
        var title = isEdit ? '编辑分组' : '添加分组';

        var html = '<div style="padding:20px;">'
            + '<form class="layui-form" lay-filter="groupForm">'
            + '<div class="layui-form-item"><label class="layui-form-label">分组名称</label><div class="layui-input-block"><input type="text" name="name" lay-verify="required" placeholder="请输入分组名称" class="layui-input" value="'+(isEdit?data.name:'')+'"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">分组编码</label><div class="layui-input-block"><input type="text" name="code" lay-verify="required" placeholder="小写字母开头，仅允许小写字母、数字、下划线" class="layui-input" value="'+(isEdit?data.code:'')+'" '+(isEdit?'':'')+'></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">排序</label><div class="layui-input-block"><input type="number" name="sort" placeholder="数字越小越靠前" class="layui-input" value="'+(isEdit?data.sort:0)+'"></div></div>'
            + '<div class="layui-form-item" style="text-align:center;margin-top:20px;">'
            + '<button type="button" class="layui-btn" id="btnSubmitGroup">提交</button>'
            + '<button type="reset" class="layui-btn layui-btn-primary">重置</button>'
            + '</div>'
            + '</form></div>';

        layer.open({
            type: 1,
            title: title,
            shade: 0.1,
            area: ['450px', '320px'],
            content: html,
            success: function(layero) {
                layero.find('#btnSubmitGroup').on('click', function() {
                    var formData = {};
                    layero.find('input[name]').each(function() {
                        var name = $(this).attr('name');
                        var val = $(this).val();
                        if (name === 'sort') val = parseInt(val) || 0;
                        formData[name] = val;
                    });

                    if (!formData.name) { layer.msg('请输入分组名称', {icon:2}); return; }
                    if (!formData.code) { layer.msg('请输入分组编码', {icon:2}); return; }
                    if (!/^[a-z][a-z0-9_]*$/.test(formData.code)) { layer.msg('分组编码格式无效', {icon:2}); return; }

                    var ajaxOpts = {
                        contentType: 'application/json',
                        data: JSON.stringify(formData),
                        success: function(res) {
                            if (res.code === 0) {
                                layer.msg(isEdit ? '更新成功' : '创建成功', {icon:1}, function() {
                                    layer.closeAll();
                                    table.reload('group-table');
                                });
                            } else {
                                layer.msg(res.message, {icon:2});
                            }
                        },
                        error: function() { layer.msg('请求失败', {icon:2}); }
                    };

                    if (isEdit) {
                        ajaxOpts.url = '/admin/friendlink/api/groups/' + data.id;
                        ajaxOpts.type = 'PUT';
                    } else {
                        ajaxOpts.url = '/admin/friendlink/api/groups';
                        ajaxOpts.type = 'POST';
                    }

                    $.ajax(ajaxOpts);
                });
            }
        });
    }
});
</script>
</body>
</html>
