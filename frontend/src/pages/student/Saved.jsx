import { Bookmark } from 'lucide-react'
import toast from 'react-hot-toast'
import { api, useApi } from '../../lib/api'
import { Button, Card, EmptyState, Loadable, PageHeader } from '../../components/ui'
import PostingCard from '../../components/PostingCard'

export default function Saved() {
  const state = useApi('/student/bookmarks')
  const remove = async (p) => {
    try {
      await api.post(`/student/postings/${p.id}/bookmark`)
      state.setData((d) => ({ ...d, postings: d.postings.filter((x) => x.id !== p.id) }))
      toast.success('Removed from saved')
    } catch (e) {
      toast.error(e.message)
    }
  }
  return (
    <>
      <PageHeader title="Saved internships" subtitle="Internships you bookmarked to apply to later." />
      <Loadable state={state}>
        {(d) => d.postings.length === 0
          ? <Card><EmptyState icon={Bookmark} title="Nothing saved yet" text="Tap the bookmark on any internship to keep it here." action={<Button to="/student/browse">Browse internships</Button>} /></Card>
          : <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{d.postings.map((p) => <PostingCard key={p.id} posting={p} onToggleSave={remove} />)}</div>}
      </Loadable>
    </>
  )
}
