import React, { useState, useEffect } from "react";
import axios from "axios";
import toast from "react-hot-toast"; // Add this import at the top if not present

// Utility to shuffle arrays
function shuffle(array) {
  let arr = array.slice();
  for (let i = arr.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [arr[i], arr[j]] = [arr[j], arr[i]];
  }
  return arr;
}

const AllocateMentors = () => {
  const [companyId, setCompanyId] = useState(null);
  const [mentors, setMentors] = useState([]);
  const [students, setStudents] = useState([]);
  const [allocations, setAllocations] = useState({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  // Fetch company ID from backend session
  useEffect(() => {
    const fetchCompanyId = async () => {
      try {
        const res = await axios.get(
          "http://localhost/InternBackend/company/api/get_company_id.php",
          { withCredentials: true }
        );
        if (res.data && res.data.company_id) {
          setCompanyId(res.data.company_id);
        }
      } catch (err) {
        setCompanyId(null);
      }
    };
    fetchCompanyId();
  }, []);

  // Fetch mentors for this company
  useEffect(() => {
    if (!companyId) return;
    const fetchMentors = async () => {
      try {
        const res = await axios.get(
          "http://localhost/InternBackend/company/api/get_mentors.php",
          { withCredentials: true }
        );
        setMentors(Array.isArray(res.data) ? res.data : []);
      } catch (err) {
        setMentors([]);
      }
    };
    fetchMentors();
  }, [companyId]);

  // Fetch accepted students for this company
  useEffect(() => {
    if (!companyId) {
      setLoading(false);
      return;
    }
    setLoading(true);
    const fetchStudents = async () => {
      try {
        const res = await axios.get(
          "http://localhost/InternBackend/company/api/get_accepted_students.php",
          { withCredentials: true }
        );
        setStudents(Array.isArray(res.data) ? res.data : []);
      } catch (err) {
        setStudents([]);
      }
      setLoading(false);
    };
    fetchStudents();
  }, [companyId]);

  // Fetch allocations
  useEffect(() => {
    if (!companyId) return;
    const fetchAllocations = async () => {
      try {
        const res = await axios.get(
          "http://localhost/InternBackend/company/api/get_mentor_allocations.php",
          { withCredentials: true }
        );
        setAllocations(res.data && typeof res.data === "object" && !Array.isArray(res.data) ? res.data : {});
      } catch (err) {
        setAllocations({});
      }
    };
    fetchAllocations();
  }, [companyId, students.length, mentors.length]);

  const isAllocated = (student) => {
    const mentorId = allocations[`${student.id}-${student.post}`];
    return !!mentorId && mentors.some(m => String(m.id) === String(mentorId));
  };

  // Allocation logic: only allocate students not already allocated
  const handleRandomAllocate = async () => {
    const newAllocations = {};
    const unallocated = students.filter(s => !isAllocated(s));
    const posts = [...new Set(unallocated.map(s => s.post))];
    const postsWithoutMentor = [];

    posts.forEach(post => {
      // Only mentors with matching expertise
      const mentorsForPost = shuffle(
        mentors.filter(
          m =>
            m.expertise &&
            m.expertise.trim().toLowerCase() === post.trim().toLowerCase()
        )
      );
      const studentsForPost = shuffle(
        unallocated.filter(
          s => s.post && s.post.trim().toLowerCase() === post.trim().toLowerCase()
        )
      );

      if (mentorsForPost.length === 0) {
        postsWithoutMentor.push(post);
        return;
      }

      studentsForPost.forEach((student, idx) => {
        const mentor = mentorsForPost[idx % mentorsForPost.length];
        newAllocations[`${student.id}-${student.post}`] = mentor.id;
      });
    });

    if (postsWithoutMentor.length > 0) {
      toast.error(
        `No mentor with matching expertise for: ${postsWithoutMentor.join(", ")}. Add one in Mentor Management.`
      );
    }
    if (Object.keys(newAllocations).length === 0) return;

    setSaving(true);
    try {
      const res = await axios.post(
        "http://localhost/InternBackend/company/api/save_mentor_allocations.php",
        { allocations: newAllocations },
        { withCredentials: true }
      );
      if (res.data && res.data.success) {
        setAllocations(prev => ({ ...prev, ...newAllocations }));
        toast.success(`Allocated ${res.data.saved} student(s).`);
      } else {
        toast.error((res.data && res.data.message) || "Failed to save allocations.");
      }
    } catch (err) {
      toast.error(err.response?.data?.message || "Failed to save allocations.");
    }
    setSaving(false);
  };

  const allAllocated = students.length > 0 && students.every(isAllocated);
  const anyAllocated = students.some(isAllocated);

  let content;
  try {
    if (loading) {
      content = <div style={{ textAlign: "center", marginTop: "2rem" }}>Loading...</div>;
    } else {
      // Remove duplicate students for the same post
      const uniqueStudents = [];
      const seen = new Set();
      students.forEach(s => {
        const key = `${s.id}-${s.post}`;
        if (!seen.has(key)) {
          uniqueStudents.push(s);
          seen.add(key);
        }
      });

      content = (
        <div style={{
          background: "#fff",
          minHeight: "60vh",
          borderRadius: 16,
          boxShadow: "0 4px 24px rgba(0,33,71,0.07)",
          padding: "2.5rem 2rem",
          border: "1.5px solid #002147",
          maxWidth: 900,
          margin: "2rem auto"
        }}>
          <h2 style={{
            color: "#002147",
            fontWeight: 700,
            fontSize: "2rem",
            marginBottom: "1.5rem",
            letterSpacing: "-1px",
          }}>
            Allocate Mentors
          </h2>
          <button
            onClick={handleRandomAllocate}
            style={{
              background: "#FF8500",
              color: "#fff",
              fontWeight: 600,
              padding: "0.6rem 1.5rem",
              border: "none",
              borderRadius: 8,
              cursor: allAllocated || saving ? "not-allowed" : "pointer",
              marginBottom: "1.5rem",
              fontSize: "1rem"
            }}
            disabled={students.length === 0 || mentors.length === 0 || allAllocated || saving}
          >
            {saving ? "Allocating..." : allAllocated ? "All Allocated" : "Allocate Randomly"}
          </button>
          <button
            onClick={async () => {
              if (!companyId) return;
              setSaving(true);
              try {
                const res = await axios.post(
                  "http://localhost/InternBackend/company/api/send_mentor_allocation_mails.php",
                  {},
                  { withCredentials: true }
                );
                if (res.data && res.data.success && res.data.mentors_emailed + res.data.students_emailed === 0) {
                  toast(res.data.message || "No new allocations to email.");
                } else if (res.data && res.data.success) {
                  toast.success(
                    `Emails sent!\nMentors: ${res.data.mentors_emailed}\nStudents: ${res.data.students_emailed}`,
                    {
                      style: {
                        background: "#002147",
                        color: "#fff",
                        borderLeft: "6px solid #FF8500",
                        fontSize: "1rem",
                        borderRadius: "0.75rem",
                        boxShadow: "0 8px 20px rgba(0,0,0,0.18)",
                      },
                      iconTheme: {
                        primary: "#FF8500",
                        secondary: "#fff",
                      },
                    }
                  );
                } else {
                  toast.error((res.data && res.data.message) || "Failed to send emails.", {
                    style: {
                      background: "#002147",
                      color: "#fff",
                      borderLeft: "6px solid #ef4444",
                      fontSize: "1rem",
                      borderRadius: "0.75rem",
                      boxShadow: "0 8px 20px rgba(0,0,0,0.18)",
                    },
                    iconTheme: {
                      primary: "#ef4444",
                      secondary: "#fff",
                    },
                  });
                }
              } catch (err) {
                toast.error(err.response?.data?.message || "Failed to send emails.");
              }
              setSaving(false);
            }}
            style={{
              background: "#002147",
              color: "#fff",
              fontWeight: 600,
              padding: "0.6rem 1.5rem",
              border: "none",
              borderRadius: 8,
              cursor: anyAllocated && !saving ? "pointer" : "not-allowed",
              marginBottom: "1.5rem",
              fontSize: "1rem",
              marginLeft: "1rem"
            }}
            disabled={!anyAllocated || saving}
          >
            {saving ? "Sending..." : "Send Mail"}
          </button>
          <div style={{
            border: "2px solid #000",
            borderRadius: 8,
            overflow: "hidden",
            marginBottom: "2rem"
          }}>
            <table style={{ width: "100%", borderCollapse: "collapse" }}>
              <thead>
                <tr style={{ background: "#f6f8fa" }}>
                  <th style={{ color: "#002147", padding: "0.75rem", textAlign: "left" }}>Student</th>
                  <th style={{ color: "#002147", padding: "0.75rem", textAlign: "left" }}>Post</th>
                  <th style={{ color: "#002147", padding: "0.75rem", textAlign: "left" }}>Mentor</th>
                </tr>
              </thead>
            </table>
            <div style={{
              maxHeight: "280px", // 5 rows × ~56px
              overflowY: "auto"
            }}>
              <table style={{ width: "100%", borderCollapse: "collapse" }}>
                <tbody>
                  {Array.isArray(uniqueStudents) && uniqueStudents.map((student) => {
                    const allocationKey = `${student.id}-${student.post}`;
                    const mentorId = allocations[allocationKey];
                    const mentor = mentors.find(m => String(m.id) === String(mentorId));
                    return (
                      <tr key={allocationKey} style={{ borderBottom: "1px solid #eee" }}>
                        <td style={{ padding: "0.75rem" }}>
                          <span style={{ fontWeight: 600 }}>{student.name}</span>
                          <br />
                          <span style={{ color: "#555", fontSize: "0.95rem" }}>{student.email}</span>
                        </td>
                        <td style={{ padding: "0.75rem", color: "#FF8500", fontWeight: 500 }}>{student.post}</td>
                        <td style={{ padding: "0.75rem" }}>
                          {mentor
                            ? <span style={{ color: "#002147", fontWeight: 600 }}>{mentor.name}</span>
                            : <span style={{ color: "#888" }}>Not allocated</span>
                          }
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </div>
          {(students.length === 0 || mentors.length === 0) && (
            <div style={{ color: "#888", fontWeight: 500 }}>
              {students.length === 0
                ? "No accepted students found for your internships."
                : "No mentors available for allocation."}
            </div>
          )}
        </div>
      );
    }
  } catch (err) {
    content = <div style={{ color: "red" }}>Error: {err.message}</div>;
  }
  return content;
};

export default AllocateMentors;

