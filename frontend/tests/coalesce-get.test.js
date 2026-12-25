import test from 'node:test'
import assert from 'node:assert/strict'
import { installGetCoalescing } from '../src/utils/coalesce-get.js'

function fakeClient() {
  const calls = []
  let beforeRequest = config => config
  const client = {
    interceptors: { request: { use: handler => { beforeRequest = handler } } },
    get: url => {
      calls.push(url)
      return Promise.resolve({ data: { list: [calls.length] } })
    },
    write: () => beforeRequest({ method: 'post' }),
  }
  return { client, calls }
}

test('gộp các request giống nhau đang chờ, mỗi nơi nhận bản riêng', async () => {
  const { client, calls } = fakeClient()
  installGetCoalescing(client)
  const [a, b] = await Promise.all([client.get('/system-date'), client.get('/system-date')])
  assert.equal(calls.length, 1)
  a.data.list.push('x')
  assert.deepEqual(b.data.list, [1])
})

test('không cache sau khi trả về, không gộp sau thao tác ghi, khi đổi chi nhánh hoặc API khác', async () => {
  const { client, calls } = fakeClient()
  let branch = 'HKT1'
  installGetCoalescing(client, () => branch)

  await client.get('/system-date')
  await client.get('/system-date')
  assert.equal(calls.length, 2)

  const beforeWrite = client.get('/system-date')
  client.write()
  const afterWrite = client.get('/system-date')
  branch = 'HKT2'
  const otherBranch = client.get('/system-date')
  await Promise.all([beforeWrite, afterWrite, otherBranch, client.get('/rooms'), client.get('/rooms')])
  assert.equal(calls.length, 7)
})
