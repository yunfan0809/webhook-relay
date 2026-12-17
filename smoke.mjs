import assert from 'node:assert/strict'
import {setTimeout as sleep} from 'node:timers/promises'
import {createHmac} from 'node:crypto'

let token
async function call(path,body,status=200,extra={}){
 const res=await fetch('http://web/api/'+path,{
  method:body===undefined?'GET':'POST',
  headers:{'Content-Type':'application/json','Accept':'application/json',Authorization:'Bearer '+token,...extra},
  body: JSON.stringify(body)
 })
 const text=await res.text()
 assert.equal(res.status,status,path+' '+text.slice(0,160))
 return text?JSON.parse(text):null
}
async function session(){
 const result=await call('session',{})
 token=result.token
 assert.ok(token)
}
for(let i=0;;i++){
 try{await session();break}catch(e){if(i>=12)throw e;await sleep(1000)}
}
const {uid}=await call('events')
const payload={event:'E1',mode:'offline'}
const time=String(Math.floor(Date.now()/1000))
const signature=createHmac('sha256',process.env.WEBHOOK_SECRET).update(uid+'.'+time+'.'+JSON.stringify(payload)).digest('hex')
const headers={'X-Time':time,'X-Signature':signature}
const path='hooks/'+uid
await call(path,{...payload,event:'E2'},401,headers)
assert.equal((await call(path,payload,202,headers)).duplicate,false)
assert.equal((await call(path,payload,202,headers)).duplicate,true)
async function waitFor(status,attempts){
 for(let i=0;i<35;i++){
  const {events}=await call('events')
  assert.equal(events.length,1)
  if(events[0].status===status){assert.equal(events[0].attempts,attempts);return}
  await sleep(1000)
 }
 assert.fail('Timeout waiting for '+status)
}
await waitFor('dead',3)
await call('events/E1/replay',{})
await waitFor('sent',1)
await session()
assert.deepEqual((await call('events')).events,[])
console.log('PASS: HMAC, deduplication, Redis worker, dead letter, replay, isolation')
