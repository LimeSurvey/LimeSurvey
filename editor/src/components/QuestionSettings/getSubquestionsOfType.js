// The subquestions the question keeps with the new type: The server deletes those
// on a scale the new type doesn't have, e.g. the columns of an Array (numbers)
// changed to Multiple choice, and all of them for a type without subquestions.
// For unknown scales, the list is returned unchanged.
export const getSubquestionsOfType = (
  subquestionScales = {},
  newType,
  subquestions = []
) => {
  const scales = subquestionScales[newType]
  if (scales === undefined) {
    return subquestions
  }

  return subquestions.filter((subquestion) => +subquestion.scaleId < scales)
}
