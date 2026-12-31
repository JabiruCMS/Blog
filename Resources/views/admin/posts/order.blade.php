@extends('layouts.master', ['disable_vue' => true])

@section('content-header')
    <h1>
        {{ trans('blog::post.title.order') }}
    </h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('dashboard.index') }}"><i class="fa fa-dashboard"></i> {{ trans('core::core.breadcrumb.home') }}</a></li>
        <li><a href="{{ route('admin.blog.post.index') }}">{{ trans('blog::post.title.post') }}</a></li>
        <li class="active">{{ trans('blog::post.title.order') }}</li>
    </ol>
@stop

@section('content')
    <p>{{ trans('blog::post.order.intro') }}</p>
    <p id="post-order-status" role="status" hidden></p>

    <div class="row post-order">
        @foreach ($lists as $list)
            <div class="col-md-6">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title">
                            {{ $list['name'] }}
                            <small>(<span data-post-count>{{ $list['posts']->count() }}</span>)</small>
                        </h3>
                        <div class="box-tools pull-right">
                            {!! Form::open(['route' => 'admin.blog.post.order.reset', 'method' => 'post']) !!}
                                <input type="hidden" name="category" value="{{ $list['id'] }}">
                                <button type="submit" class="btn btn-default btn-sm btn-flat" title="{{ trans('blog::post.order.back to date order hint') }}">
                                    <i class="fa fa-undo"></i> {{ trans('blog::post.order.back to date order') }}
                                </button>
                            {!! Form::close() !!}
                        </div>
                    </div>
                    <div class="box-body">
                        <div class="dd" data-category="{{ $list['id'] }}">
                            @if ($list['posts']->isEmpty())
                                <div class="dd-empty"></div>
                            @else
                                <ol class="dd-list">
                                    @foreach ($list['posts'] as $post)
                                        <li class="dd-item" data-id="{{ $post->id }}">
                                            <a class="btn btn-sm btn-default btn-flat post-order-edit" href="{{ route('admin.blog.post.edit', [$post->id]) }}" title="{{ trans('blog::post.title.edit post') }}">
                                                <i class="fa fa-pencil"></i>
                                            </a>
                                            <div class="dd-handle">
                                                {{ $post->title ?: optional($post->translations->first())->title }}
                                                <small class="text-muted">{{ $post->post_date?->format('Y-m-d') }}</small>
                                                @if ($post->status !== \Modules\Blog\Entities\Status::PUBLISHED)
                                                    <span class="label {{ $post->present()->statusLabelClass }}">{{ $post->present()->status }}</span>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            @if ($loop->iteration % 2 === 0)
                <div class="clearfix visible-md-block visible-lg-block"></div>
            @endif
        @endforeach
    </div>
@stop

@push('css-stack')
    <link href="{!! Module::asset('menu:css/nestable.css') !!}" rel="stylesheet" type="text/css" />
    <style>
        .post-order .dd { max-width: none; }
        .post-order .dd-item { display: flex; align-items: flex-start; gap: 6px; }
        .post-order .dd-item > .dd-handle { flex: 1 1 auto; min-width: 0; height: auto; cursor: move; }
        .post-order .dd-item > .post-order-edit { flex: none; margin-top: 5px; }
        .post-order .dd-empty { min-height: 60px; }
    </style>
@endpush

@push('js-stack')
    <script src="{!! Module::asset('menu:js/jquery.nestable.js') !!}"></script>
    <script>
        $(document).ready(function () {
            var status = $('#post-order-status');
            var lists = $('.post-order .dd');
            var saved = lists.map(function () { return [postsOf(this)]; }).get();
            var timer = null;

            // one group: a post can be dragged into another category; one level: posts do not nest
            lists.nestable({group: 1, maxDepth: 1});

            // The library reports a move between two lists on the list the post left only, so every list is
            // compared with what was saved last.
            lists.on('change', function () {
                clearTimeout(timer);
                timer = setTimeout(save, 150);
            });

            function postsOf(list) {
                return $(list).find('.dd-item').map(function () { return $(this).data('id'); }).get();
            }

            // A list is saved when it gained a post or its posts changed places. One that only lost a post keeps
            // its order as it was: a category ordered by date stays ordered by date.
            function changedLists() {
                return lists.filter(function (index) {
                    var now = postsOf(this);
                    var before = saved[index];
                    var stayed = now.filter(function (id) { return before.indexOf(id) !== -1; });
                    var kept = before.filter(function (id) { return now.indexOf(id) !== -1; });

                    return now.length !== stayed.length || stayed.join() !== kept.join();
                }).get();
            }

            function save() {
                var changed = changedLists().map(function (list) {
                    return {category: $(list).data('category') || null, posts: postsOf(list)};
                });
                var current = lists.map(function () { return [postsOf(this)]; }).get();

                lists.each(function () {
                    $(this).closest('.box').find('[data-post-count]').text(postsOf(this).length);
                });
                if (!changed.length) {
                    return;
                }

                $.ajax({
                    type: 'POST',
                    url: '{{ route('admin.blog.post.order.save') }}',
                    contentType: 'application/json',
                    data: JSON.stringify({lists: changed}),
                    headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}'},
                    dataType: 'json'
                }).done(function (response) {
                    saved = current;
                    show(response.message, 'text-success');
                }).fail(function () {
                    show(@json(trans('blog::messages.order not saved')), 'text-danger');
                });
            }

            function show(message, className) {
                status.removeClass('text-success text-danger').addClass(className).text(message).prop('hidden', false);
            }
        });
    </script>
@endpush
