import re,glob,json,html,sys
attr=re.compile(r'''\s((?:x-[\w:.\-]+|@[\w.:\-]+|:[\w.\-]+|wire:[\w.\-]+))=(?:"([^"]*)"|'([^']*)')''',re.S)
skip_wire={'wire:model','wire:key','wire:loading','wire:target','wire:navigate','wire:ignore','wire:poll','wire:dirty','wire:offline','wire:transition','wire:stream','wire:replace','wire:current','wire:cloak','wire:show','wire:text','wire:ref','wire:sort'}
out=[]
for f in sorted(glob.glob('resources/views/**/*.blade.php',recursive=True)):
    t=open(f,encoding='utf-8').read()
    for m in attr.finditer(t):
        name=m.group(1); val=m.group(2) if m.group(2) is not None else m.group(3)
        start=t.rfind('<',0,m.start())
        tag=t[start:start+3]
        if name.startswith(':') and tag=='<x-': continue
        if name.startswith('@') and not re.match(r'@[a-z]', name): continue
        if name.startswith('@') and name[1:].split('.')[0] in ('if','foreach','for','php','csrf','error','js','json','class','style','selected','checked','disabled','readonly','required','unless','isset','endif','else','auth','guest','livewire','vite','include','props','method','production','env'): continue
        base=name.split('.')[0]
        if base.startswith('wire:') and (base in skip_wire or base.startswith('wire:model') or base.startswith('wire:loading')): continue
        if base in ('x-for','x-ref','x-cloak','x-transition','x-trap','x-ignore','x-teleport','x-id','x-collapse','x-intersect','x-anchor','x-mask','x-sort') : continue
        if base.startswith('x-transition') or base.startswith('x-trap') or base.startswith('x-mask'): continue
        if base=='x-model' or base.startswith('x-model'): continue
        if base=='x-data' and val.strip()=='' : continue
        v=html.unescape(val)
        # Blade ifadelerini JS değişmeziyle değiştir
        v=re.sub(r"@js\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)","'X'",v)
        v=re.sub(r"'(?:[^'\\]|\\.)*?\{\{.*?\}\}(?:[^'\\]|\\.)*?'","'X'",v,flags=re.S)
        v=re.sub(r"\{\{.*?\}\}|\{!!.*?!!\}","0",v,flags=re.S)
        if '@' in v and re.search(r'@(if|foreach|php)',v): continue
        out.append({'f':f.replace('resources/views/',''),'l':t[:m.start()].count('\n')+1,'a':name,'e':v.strip()})
json.dump(out,open(sys.argv[1],'w'),ensure_ascii=False)
print(len(out),'ifade')
