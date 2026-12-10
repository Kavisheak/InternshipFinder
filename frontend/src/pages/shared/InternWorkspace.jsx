import { useParams } from 'react-router-dom'
import Workspace from '../../components/internship/Workspace'

/** Staff view of one internship (mentor, company HR or admin). */
export default function InternWorkspace({ back }) {
  const { id } = useParams()
  return <Workspace key={id} id={id} back={back} />
}
