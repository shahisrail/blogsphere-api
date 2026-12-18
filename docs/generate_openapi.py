"""Generate the checked-in Swagger document from BlogSphere's API contract.
Run: python3 docs/generate_openapi.py (from backend/).
"""
import json
from pathlib import Path

OUT = Path(__file__).resolve().parents[1] / 'public/docs/openapi.json'
ref = lambda name: {'$ref': f'#/components/schemas/{name}'}
array = lambda item: {'type': 'array', 'items': ref(item) if isinstance(item, str) else item}
string = lambda **extra: {'type': 'string', **extra}
integer = lambda **extra: {'type': 'integer', **extra}
boolean = {'type': 'boolean'}
file = {'type': 'string', 'format': 'binary'}

schemas = {
    'User': {'type': 'object', 'properties': {'id': integer(), 'name': string(), 'email': string(format='email'), 'role': string(enum=['user', 'admin']), 'bio': string(nullable=True), 'avatar': string(nullable=True), 'cover_photo': string(nullable=True), 'website': string(nullable=True), 'social_url': string(nullable=True), 'blocked': boolean}},
    'Post': {'type': 'object', 'properties': {'id': integer(), 'title': string(), 'excerpt': string(), 'content': string(), 'content_format': string(enum=['markdown', 'html']), 'slug': string(nullable=True), 'category': string(), 'tags': array(string()), 'image': string(nullable=True), 'seo_title': string(nullable=True), 'meta_description': string(nullable=True), 'scheduled_at': string(format='date-time', nullable=True), 'status': string(enum=['draft', 'pending', 'scheduled', 'published', 'rejected']), 'featured': boolean, 'views': integer(), 'reading_time': integer(), 'reactions_count': integer(), 'comments_count': integer(), 'bookmarks_count': integer(), 'bookmarked': boolean, 'reaction': string(nullable=True), 'user': ref('User')}},
    'Comment': {'type': 'object', 'properties': {'id': integer(), 'post_id': integer(), 'parent_id': integer(nullable=True), 'body': string(), 'created_at': string(format='date-time'), 'user': ref('User')}},
    'Report': {'type': 'object', 'properties': {'id': integer(), 'reason': string(), 'status': string(), 'post': ref('Post'), 'user': ref('User')}},
    'Collection': {'type': 'object', 'properties': {'id': integer(), 'name': string(), 'posts': array('Post')}},
    'History': {'type': 'object', 'properties': {'post': ref('Post'), 'is_read': boolean, 'viewed_at': string(format='date-time')}},
    'Author': {'type': 'object', 'properties': {'user': ref('User'), 'posts': array('Post'), 'following': boolean, 'followers_count': integer(), 'following_count': integer(), 'reactions_count': integer()}},
    'SiteSettings': {'type': 'object', 'properties': {'name': string(), 'description': string(), 'logo': string(nullable=True), 'favicon': string(nullable=True)}},
    'Activity': {'type': 'object', 'properties': {'id': integer(), 'message': string(), 'user_name': string(), 'created_at': string(format='date-time')}},
    'AdminAudit': {'type': 'object', 'properties': {'id': integer(), 'action': string(), 'details': string(nullable=True), 'user_name': string(nullable=True), 'created_at': string(format='date-time')}},
    'PaginatedPosts': {'type': 'object', 'properties': {'data': array('Post'), 'current_page': integer(), 'last_page': integer(), 'per_page': integer(), 'total': integer()}},
    'Error': {'type': 'object', 'properties': {'message': string(), 'errors': {'type': 'object', 'additionalProperties': array(string())}}},
    'Ok': {'type': 'object', 'properties': {'ok': boolean}},
    'Token': {'type': 'object', 'properties': {'user': ref('User'), 'token': string()}},
}

post_fields = {'title': string(maxLength=180), 'excerpt': string(maxLength=300), 'content': string(description='Markdown or sanitized rich-text HTML'), 'content_format': string(enum=['markdown', 'html'], default='markdown'), 'category': string(), 'status': string(enum=['draft', 'pending', 'scheduled']), 'slug': string(maxLength=190), 'seo_title': string(maxLength=180), 'meta_description': string(maxLength=300), 'tags': array(string(maxLength=30)), 'scheduled_at': string(format='date-time'), 'cover': file, 'remove_cover': boolean}

def body(properties, required=(), multipart=False):
    schema = {'type': 'object', 'properties': properties}
    if required: schema['required'] = list(required)
    return {'required': True, 'content': {('multipart/form-data' if multipart else 'application/json'): {'schema': schema}}}

bodies = {
    'register': body({'name': string(maxLength=100), 'email': string(format='email'), 'password': string(minLength=8)}, ['name', 'email', 'password']),
    'login': body({'email': string(format='email'), 'password': string()}, ['email', 'password']),
    'post': body(post_fields, ['title', 'excerpt', 'content', 'category', 'status'], True),
    'post-json': body({k:v for k,v in post_fields.items() if k != 'cover'}, ['title', 'excerpt', 'content', 'category', 'status']),
    'image': body({'image': file}, ['image'], True),
    'reaction': body({'type': string(enum=['like', 'love', 'insightful'])}, ['type']),
    'comment': body({'body': string(maxLength=2000), 'parent_id': integer(nullable=True)}, ['body']),
    'report': body({'reason': string(maxLength=1000)}, ['reason']),
    'collection': body({'name': string(maxLength=80)}, ['name']),
    'profile': body({'name': string(maxLength=100), 'bio': string(maxLength=1000), 'website': string(format='uri'), 'social_url': string(format='uri'), 'avatar_file': file, 'cover_file': file}, ['name'], True),
    'profile-json': body({'name': string(maxLength=100), 'bio': string(maxLength=1000), 'website': string(format='uri'), 'social_url': string(format='uri')}, ['name']),
    'moderate': body({'status': string(enum=['published', 'pending', 'rejected', 'draft']), 'featured': boolean}),
    'block': body({'blocked': boolean}, ['blocked']),
    'resolve': body({'status': string(enum=['resolved'])}, ['status']),
    'category': body({'name': string(maxLength=60)}, ['name']),
    'tag': body({'name': string(maxLength=30)}, ['name']),
    'settings': body({'name': string(maxLength=100), 'description': string(maxLength=300), 'logo_file': file, 'favicon_file': file}, ['name'], True),
    'settings-json': body({'name': string(maxLength=100), 'description': string(maxLength=300)}, ['name']),
}

# method, URL, tag, summary, response schema, request body, permission
operations = [
    ('post','/register','Authentication','Register a writer','Token','register','public'),
    ('post','/login','Authentication','Log in and obtain a Sanctum token','Token','login','public'),
    ('post','/logout','Authentication','Revoke the current token','Ok',None,'member'),
    ('get','/categories','Discovery','List categories',array(string()),None,'public'),
    ('get','/tags','Discovery','List managed tags',array(string()),None,'public'),
    ('get','/site-settings','Discovery','Read website branding','SiteSettings',None,'public'),
    ('get','/posts','Posts','List published stories',array('Post'),None,'optional'),
    ('get','/posts/popular','Posts','List five most popular published stories',array('Post'),None,'optional'),
    ('get','/posts/by-slug/{slug}','Posts','Read a story by its URL slug','Post',None,'optional'),
    ('post','/posts','Posts','Create draft or submit story','Post','post','member'),
    ('get','/posts/{post}','Posts','Read a visible story','Post',None,'optional'),
    ('get','/posts/{post}/related','Posts','List related published stories',array('Post'),None,'optional'),
    ('put','/posts/{post}','Posts','Update own story (JSON)','Post','post-json','member'),
    ('post','/posts/{post}','Posts','Update own story with cover upload (multipart)','Post','post','member'),
    ('delete','/posts/{post}','Posts','Delete own story','Ok',None,'member'),
    ('post','/posts/{post}/view','Posts','Record published story view','Post',None,'optional'),
    ('post','/posts/{post}/reaction','Engagement','Toggle reaction','Post','reaction','member'),
    ('post','/posts/{post}/bookmark','Engagement','Toggle bookmark','Post',None,'member'),
    ('get','/posts/{post}/comments','Engagement','List comments and replies',array('Comment'),None,'optional'),
    ('post','/posts/{post}/comments','Engagement','Write comment or reply',array('Comment'),'comment','member'),
    ('post','/posts/{post}/report','Engagement','Report published story','Ok','report','member'),
    ('post','/uploads/editor','Uploads','Upload inline editor image',{'type':'object','properties':{'url':string()}},'image','member'),
    ('get','/me/posts','My account','List own stories',array('Post'),None,'member'),
    ('get','/me/bookmarks','My account','List bookmarks',array('Post'),None,'member'),
    ('get','/me/collections','My account','List bookmark collections',array('Collection'),None,'member'),
    ('post','/me/collections','My account','Create bookmark collection','Collection','collection','member'),
    ('delete','/me/collections/{collection}','My account','Delete bookmark collection','Ok',None,'member'),
    ('post','/me/collections/{collection}/posts/{post}','My account','Toggle story in collection',{'type':'object','properties':{'saved':boolean}},None,'member'),
    ('get','/me/history','My account','List reading history',array('History'),None,'member'),
    ('patch','/me/history/{post}','My account','Mark story as read','Ok',None,'member'),
    ('delete','/me/history/{post}','My account','Remove story from history','Ok',None,'member'),
    ('get','/me/notifications','My account','List notifications',array('Activity'),None,'member'),
    ('put','/me','My account','Update profile (JSON)','User','profile-json','member'),
    ('post','/me','My account','Update profile with image uploads (multipart)','User','profile','member'),
    ('get','/authors/{user}','Authors','Read author profile','Author',None,'optional'),
    ('get','/authors/{user}/followers','Authors','List followers',array('User'),None,'public'),
    ('get','/authors/{user}/following','Authors','List followed authors',array('User'),None,'public'),
    ('post','/authors/{user}','Authors','Toggle follow','Author',None,'member'),
    ('get','/admin/posts','Admin','List all stories',array('Post'),None,'admin'),
    ('patch','/admin/posts/{post}','Admin','Moderate or feature story','Post','moderate','admin'),
    ('get','/admin/users','Admin','List users',array('User'),None,'admin'),
    ('patch','/admin/users/{user}','Admin','Block or unblock user','User','block','admin'),
    ('get','/admin/comments','Admin','List comments',array('Comment'),None,'admin'),
    ('delete','/admin/comments/{comment}','Admin','Delete comment','Ok',None,'admin'),
    ('get','/admin/reports','Admin','List reports',array('Report'),None,'admin'),
    ('patch','/admin/reports/{report}','Admin','Resolve report','Report',None,'admin'),
    ('get','/admin/categories','Admin','List categories',array(string()),None,'admin'),
    ('post','/admin/categories','Admin','Create category',array(string()),'category','admin'),
    ('delete','/admin/categories/{name}','Admin','Delete unused category',array(string()),None,'admin'),
    ('post','/admin/tags','Admin','Create managed tag',array(string()),'tag','admin'),
    ('delete','/admin/tags/{tag}','Admin','Delete managed tag',array(string()),None,'admin'),
    ('put','/admin/settings','Admin','Update website branding (JSON)','SiteSettings','settings-json','admin'),
    ('post','/admin/settings','Admin','Update website branding with image uploads (multipart)','SiteSettings','settings','admin'),
    ('get','/admin/activity','Admin','List administrator audit actions',array('AdminAudit'),None,'admin'),
]

paths = {}
for method, path, tag, summary, response, request, permission in operations:
    success = ref(response) if isinstance(response, str) else response
    operation = {'tags':[tag], 'summary':summary, 'operationId':method + ''.join(x.title() for x in path.replace('{','').replace('}','').split('/')), 'responses':{'200':{'description':'Success','content':{'application/json':{'schema':success}}}}}
    if request: operation['requestBody'] = bodies[request]
    if permission != 'public': operation['security'] = [{'bearerAuth':[]}] if permission != 'optional' else [{}, {'bearerAuth':[]}]
    if permission == 'admin': operation['description'] = 'Requires an administrator Sanctum token.'
    elif permission == 'member': operation['description'] = 'Requires a signed-in, unblocked user.'
    if path.startswith('/posts/{post}') and method == 'get': operation['description'] = 'Published stories are public; drafts require the owner or an admin token.'
    for param in ('post','user','collection','comment','report','name','tag','slug'):
        if '{'+param+'}' in path:
            operation.setdefault('parameters',[]).append({'name':param,'in':'path','required':True,'schema':integer() if param not in ('name','tag','slug') else string()})
    if method == 'get' and path in ('/posts', '/me/posts', '/me/bookmarks', '/admin/posts'):
        operation['parameters'] = operation.get('parameters', []) + [
            {'name':'page','in':'query','required':False,'schema':integer(minimum=1),'description':'When present, returns a paginated object instead of an array.'},
            {'name':'per_page','in':'query','required':False,'schema':integer(minimum=1,maximum=50,default=12)},
        ]
        operation['responses']['200']['content']['application/json']['schema'] = {'oneOf':[array('Post'), ref('PaginatedPosts')]}
    for code, label in [('401','Unauthenticated'),('403','Forbidden'),('404','Not found'),('422','Validation error'),('500','Server error')]:
        operation['responses'][code] = {'description':label,'content':{'application/json':{'schema':ref('Error')}}}
    paths.setdefault(path,{})[method] = operation

spec = {
    'openapi':'3.0.3',
    'info':{'title':'BlogSphere API','version':'1.0.0','description':'Laravel 12 and Sanctum API for BlogSphere. Use Authorize with a Bearer token from /login. Try write endpoints against a disposable test account; they change data.'},
    'servers':[{'url':'/api','description':'Current BlogSphere backend'}],
    'tags':[{'name':name} for name in ['Authentication','Discovery','Posts','Engagement','Uploads','My account','Authors','Admin']],
    'paths':paths,
    'components':{'securitySchemes':{'bearerAuth':{'type':'http','scheme':'bearer','bearerFormat':'Sanctum token'}},'schemas':schemas},
}
OUT.write_text(json.dumps(spec,indent=2)+'\n')
print(f'Wrote {OUT} with {sum(map(len,paths.values()))} operations')
