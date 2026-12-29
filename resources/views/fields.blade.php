@foreach($spec as $key=>$def)
@php([$label,$type,$required]=is_array($def)?array_pad($def,3,false):[$def,'text',false])
@php($value=old($key,data_get($values,$key)))
@if($type==='checkbox')<label class="check"><input type="hidden" name="{{$key}}" value="0"><input type="checkbox" name="{{$key}}" value="1" @checked($value)> {{$label}}</label>
@else<label @class(['span'=>$type==='textarea'])>{{$label}}
@if(is_iterable($type))<select name="{{$key}}" @required($required)><option value="">Select…</option>
@foreach($type as $id=>$name)<option value="{{$id}}" @selected((string)$id===(string)$value)>{{$name}}</option>@endforeach</select>
@elseif($type==='textarea')<textarea rows="3" name="{{$key}}" @required($required)>{{$value}}</textarea>
@else<input type="{{$type?:'text'}}" name="{{$key}}" @if(!in_array($type,['file','password'])) value="{{$value}}" @elseif($type==='file') accept="image/png,image/jpeg" @else autocomplete="new-password" @endif @required($required)>
@endif</label>@endif
@endforeach
