// Submit prediction
document.getElementById('predictionForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = {
        project_name: document.getElementById('projectName').value,
        budget: parseFloat(document.getElementById('budget').value),
        population: parseInt(document.getElementById('population').value),
        internet_access: parseFloat(document.getElementById('internetAccess').value),
        literacy_rate: parseFloat(document.getElementById('literacyRate').value),
        duration: parseInt(document.getElementById('duration').value),
        project_type: document.getElementById('projectType').value,
        infrastructure_level: document.getElementById('infrastructure').value
    };
    
    fetch('api.php?request=predict', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(formData)
    })
    .then(response => response.json())
    .then(data => {
        console.log('Success:', data);
        displayPrediction(formData, data.prediction);
    })
    .catch((error) => {
        console.error('Error:', error);
    });
});

// Load projects
fetch('api.php?request=projects')
    .then(response => response.json())
    .then(data => {
        console.log('Projects:', data);
        // Update table with data
    });

// Load statistics
fetch('api.php?request=statistics')
    .then(response => response.json())
    .then(data => {
        console.log('Statistics:', data);
        // Update dashboard with stats
    });